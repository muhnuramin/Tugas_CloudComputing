import asyncio

import pytest

from app.config.config import settings
from app.services import siakad_service


def test_confirm_telegram_link_calls_siadak_with_internal_auth(monkeypatch):
    monkeypatch.setattr(settings, "SIAKAD_INTERNAL_BASE_URL", "http://siakad")
    monkeypatch.setattr(settings, "INTERNAL_API_TOKEN", "internal-secret")
    request_data = {}

    class FakeResponse:
        status_code = 200

        def json(self):
            return {"linked": True}

        def raise_for_status(self):
            return None

    class FakeClient:
        def __init__(self, timeout):
            assert timeout == 15

        async def __aenter__(self):
            return self

        async def __aexit__(self, exc_type, exc, traceback):
            return None

        async def post(self, url, json, headers):
            request_data.update(url=url, json=json, headers=headers)
            return FakeResponse()

    monkeypatch.setattr(siakad_service.httpx, "AsyncClient", FakeClient)

    assert asyncio.run(siakad_service.confirm_telegram_link("one-time-code", 123456789))
    assert request_data == {
        "url": "http://siakad/api/internal/telegram/confirm-link",
        "json": {"token": "one-time-code", "chat_id": "123456789"},
        "headers": {"X-Internal-Token": "internal-secret"},
    }


def test_confirm_telegram_link_requires_internal_configuration(monkeypatch):
    monkeypatch.setattr(settings, "SIAKAD_INTERNAL_BASE_URL", None)
    monkeypatch.setattr(settings, "INTERNAL_API_TOKEN", "internal-secret")

    with pytest.raises(RuntimeError):
        asyncio.run(siakad_service.confirm_telegram_link("one-time-code", 123456789))
