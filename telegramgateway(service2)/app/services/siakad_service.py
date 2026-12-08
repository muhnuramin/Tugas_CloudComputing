import httpx

from app.config.config import settings


async def confirm_telegram_link(token: str, chat_id: int) -> bool:
    base_url = settings.SIAKAD_INTERNAL_BASE_URL
    internal_token = settings.INTERNAL_API_TOKEN

    if not base_url or not internal_token:
        raise RuntimeError("Internal SIAKAD connection is not configured.")

    async with httpx.AsyncClient(timeout=15) as client:
        response = await client.post(
            f"{base_url.rstrip('/')}/api/internal/telegram/confirm-link",
            json={'token': token, 'chat_id': str(chat_id)},
            headers={'X-Internal-Token': internal_token},
        )

    if response.status_code in (409, 422):
        return False

    response.raise_for_status()
    return response.json().get('linked') is True
