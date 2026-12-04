from fastapi import APIRouter, HTTPException, Request, status
from aiogram import types
from app.core.security import validate_webhook_secret
from app.services.bot_service import bot, dp
import logging

logger = logging.getLogger(__name__)

router = APIRouter()

@router.post("/webhook")
async def telegram_webhook(request: Request):
    if not validate_webhook_secret(request.headers):
        raise HTTPException(
            status_code=status.HTTP_403_FORBIDDEN,
            detail="Invalid webhook secret",
        )

    try:
        data = await request.json()
        update = types.Update.model_validate(data)
        await dp.feed_update(bot, update)
        return {"OK": True}
    except ValueError as exc:
        logger.warning("Invalid Telegram webhook payload: %s", exc)
        raise HTTPException(
            status_code=status.HTTP_400_BAD_REQUEST,
            detail="Invalid Telegram webhook payload",
        ) from exc
    except Exception as exc:
        logger.exception("Failed to process Telegram webhook update")
        raise HTTPException(
            status_code=status.HTTP_500_INTERNAL_SERVER_ERROR,
            detail="Failed to process Telegram webhook update",
        ) from exc
