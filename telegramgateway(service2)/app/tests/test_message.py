from types import SimpleNamespace
from unittest.mock import AsyncMock

import pytest
from fastapi.testclient import TestClient
from sqlalchemy import create_engine
from sqlalchemy.orm import sessionmaker
from sqlalchemy.pool import StaticPool

from app.config.config import settings
from app.models.outbound_message import OutboundMessage
from app.routers import message as message_router
from app.main import app
from app.services import bot_service


@pytest.fixture
def client_and_db(monkeypatch):
    engine = create_engine(
        "sqlite://",
        connect_args={"check_same_thread": False},
        poolclass=StaticPool,
    )
    OutboundMessage.__table__.create(engine)
    test_session = sessionmaker(autocommit=False, autoflush=False, bind=engine)
    monkeypatch.setattr(message_router, "SessionLocal", test_session)
    monkeypatch.setattr(settings, "INTERNAL_API_TOKEN", "test-internal-token")
    with TestClient(app) as client:
        yield client, test_session
    engine.dispose()


def test_send_message_requires_internal_token(client_and_db, monkeypatch):
    client, _ = client_and_db
    send_message = AsyncMock()
    monkeypatch.setattr(message_router.bot, "send_message", send_message)

    response = client.post(
        "/send-message",
        json={"chat_id": "123456789", "text": "Private message"},
    )

    assert response.status_code == 401
    send_message.assert_not_awaited()


def test_sent_message_is_recorded_and_duplicate_payload_is_rejected(client_and_db, monkeypatch):
    client, test_session = client_and_db
    send_message = AsyncMock(return_value=SimpleNamespace(message_id=321))
    monkeypatch.setattr(message_router.bot, "send_message", send_message)
    headers = {"X-Internal-Token": "test-internal-token"}
    payload = {"chat_id": "123456789", "text": "Private message"}

    first_response = client.post("/send-message", json=payload, headers=headers)
    duplicate_response = client.post("/send-message", json=payload, headers=headers)

    assert first_response.status_code == 200
    assert first_response.json()["message_id"] == 321
    assert duplicate_response.status_code == 409
    send_message.assert_awaited_once()
    with test_session() as db:
        messages = db.query(OutboundMessage).all()
        assert len(messages) == 1
        assert messages[0].status == "sent"
        assert messages[0].message_id == 321
        assert messages[0].error is None


def test_failed_message_is_recorded_and_can_be_retried(client_and_db, monkeypatch):
    client, test_session = client_and_db
    send_message = AsyncMock(
        side_effect=[
            RuntimeError("Telegram unavailable"),
            SimpleNamespace(message_id=322),
        ]
    )
    monkeypatch.setattr(message_router.bot, "send_message", send_message)
    headers = {"X-Internal-Token": "test-internal-token"}
    payload = {"chat_id": "123456789", "text": "Private message"}

    first_response = client.post("/messages", json=payload, headers=headers)
    retry_response = client.post("/messages", json=payload, headers=headers)

    assert first_response.status_code == 502
    assert retry_response.status_code == 200
    with test_session() as db:
        message = db.query(OutboundMessage).one()
        assert message.status == "sent"
        assert message.message_id == 322
        assert message.error is None
        assert message.attempt_count == 2
    assert send_message.await_count == 2


def test_distinct_login_events_with_same_text_are_not_deduplicated(client_and_db, monkeypatch):
    client, test_session = client_and_db
    send_message = AsyncMock(
        side_effect=[
            SimpleNamespace(message_id=323),
            SimpleNamespace(message_id=324),
        ]
    )
    monkeypatch.setattr(message_router.bot, "send_message", send_message)
    headers = {"X-Internal-Token": "test-internal-token"}

    first_response = client.post(
        "/send-message",
        json={
            "chat_id": "-1001234567890",
            "text": "Login notification",
            "audience": "general",
            "idempotency_key": "login-event-1",
        },
        headers=headers,
    )
    second_response = client.post(
        "/send-message",
        json={
            "chat_id": "-1001234567890",
            "text": "Login notification",
            "audience": "general",
            "idempotency_key": "login-event-2",
        },
        headers=headers,
    )

    assert first_response.status_code == 200
    assert second_response.status_code == 200
    assert send_message.await_count == 2
    with test_session() as db:
        messages = db.query(OutboundMessage).order_by(OutboundMessage.id).all()
        assert len(messages) == 2


def test_personal_message_cannot_target_a_group_chat(client_and_db, monkeypatch):
    client, _ = client_and_db
    send_message = AsyncMock()
    monkeypatch.setattr(message_router.bot, "send_message", send_message)

    response = client.post(
        "/send-message",
        json={"chat_id": "-1001234567890", "text": "Private message"},
        headers={"X-Internal-Token": "test-internal-token"},
    )

    assert response.status_code == 422
    send_message.assert_not_awaited()


def test_webhook_requires_telegram_secret(monkeypatch):
    monkeypatch.setattr(settings, "TELEGRAM_WEBHOOK_SECRET_TOKEN", "test-webhook-secret")
    feed_update = AsyncMock()
    monkeypatch.setattr(bot_service.dp, "feed_update", feed_update)

    with TestClient(app) as client:
        response = client.post("/webhook", json={"update_id": 1})

    assert response.status_code == 403
    feed_update.assert_not_awaited()


def test_webhook_accepts_valid_secret(monkeypatch):
    monkeypatch.setattr(settings, "TELEGRAM_WEBHOOK_SECRET_TOKEN", "test-webhook-secret")
    feed_update = AsyncMock()
    monkeypatch.setattr(bot_service.dp, "feed_update", feed_update)

    with TestClient(app) as client:
        response = client.post(
            "/webhook",
            json={"update_id": 1},
            headers={"X-Telegram-Bot-Api-Secret-Token": "test-webhook-secret"},
        )

    assert response.status_code == 200
    feed_update.assert_awaited_once()
