import hashlib
import json
import logging

from fastapi import APIRouter, Depends, HTTPException, Request, status
from sqlalchemy.exc import IntegrityError

from app.config.config import settings
from app.core.security import validate_internal_token
from app.db.session import SessionLocal
from app.models.outbound_message import OutboundMessage
from app.schemas.message import SendMessageRequest, SendMessageResponse
from app.services.bot_service import bot

logger = logging.getLogger(__name__)


async def require_internal_token(request: Request) -> None:
    if not settings.INTERNAL_API_TOKEN:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="Internal API authentication is not configured",
        )
    if not validate_internal_token(request.headers):
        raise HTTPException(
            status_code=status.HTTP_401_UNAUTHORIZED,
            detail="Invalid internal token",
        )


router = APIRouter(
    tags=["messages"],
    dependencies=[Depends(require_internal_token)],
)


def _create_outbound_message(payload: SendMessageRequest, chat_id: str) -> OutboundMessage:
    fingerprint_data = json.dumps(
        {
            "audience": payload.audience,
            "chat_id": chat_id,
            "idempotency_key": payload.idempotency_key,
            "parse_mode": payload.parse_mode,
            "text": payload.text,
        },
        ensure_ascii=False,
        sort_keys=True,
        separators=(",", ":"),
    )
    content_hash = hashlib.sha256(fingerprint_data.encode("utf-8")).hexdigest()

    with SessionLocal() as db:
        existing = (
            db.query(OutboundMessage)
            .filter_by(content_hash=content_hash)
            .with_for_update()
            .first()
        )
        if existing:
            if existing.status != "failed":
                raise HTTPException(
                    status_code=status.HTTP_409_CONFLICT,
                    detail="Duplicate message rejected",
                )
            existing.status = "pending"
            existing.attempt_count += 1
            existing.error = None
            message = existing
        else:
            message = OutboundMessage(
                chat_id=chat_id,
                audience=payload.audience,
                content_hash=content_hash,
            )
            db.add(message)

        try:
            db.commit()
        except IntegrityError as exc:
            db.rollback()
            raise HTTPException(
                status_code=status.HTTP_409_CONFLICT,
                detail="Duplicate message rejected",
            ) from exc
        db.refresh(message)
        return message


def _update_outbound_message(
    message_id: int,
    delivery_status: str,
    telegram_message_id: int | None = None,
    error: str | None = None,
) -> None:
    with SessionLocal() as db:
        message = db.get(OutboundMessage, message_id)
        if message is None:
            raise RuntimeError(f"Outbound message record {message_id} was not found.")

        message.status = delivery_status
        message.message_id = telegram_message_id
        message.error = error
        db.commit()


@router.post("/send-message", response_model=SendMessageResponse)
@router.post("/messages", response_model=SendMessageResponse)
async def send_message(payload: SendMessageRequest):
    chat_id = str(payload.chat_id)
    if payload.audience == "personal" and (
        not chat_id.isascii() or not chat_id.isdigit() or int(chat_id) <= 0
    ):
        raise HTTPException(
            status_code=status.HTTP_422_UNPROCESSABLE_ENTITY,
            detail="Personal messages require a positive numeric private chat ID",
        )

    message = _create_outbound_message(payload, chat_id)

    try:
        sent = await bot.send_message(
            chat_id=payload.chat_id,
            text=payload.text,
            parse_mode=payload.parse_mode,
        )
    except Exception as exc:
        error = str(exc)
        if settings.TELEGRAM_BOT_TOKEN:
            error = error.replace(settings.TELEGRAM_BOT_TOKEN, "[REDACTED]")
        _update_outbound_message(message.id, "failed", error=error[:2000])
        logger.error(
            "Telegram delivery failed for outbound message %s: %s",
            message.id,
            error[:2000],
        )
        raise HTTPException(
            status_code=status.HTTP_502_BAD_GATEWAY,
            detail="Failed to deliver Telegram message",
        ) from exc

    _update_outbound_message(message.id, "sent", telegram_message_id=sent.message_id)
    logger.info("Telegram outbound message %s delivered", message.id)
    return SendMessageResponse(
        ok=True,
        message_id=sent.message_id,
        chat_id=payload.chat_id,
        detail="Pesan berhasil dikirim",
    )
