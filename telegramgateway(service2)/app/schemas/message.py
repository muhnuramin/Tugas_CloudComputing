from pydantic import BaseModel, Field
from typing import Literal, Optional, Union

class SendMessageRequest(BaseModel):
    chat_id: Union[int, str] = Field(
        ...,
        description="Private Telegram chat ID or configured general-notification destination"
    )
    text: str = Field(
        ...,
        min_length=1,
        max_length=4096,
        description="Message text"
    )
    parse_mode: Optional[str] = Field(
        "HTML",
        description="Telegram formatting mode"
    )
    audience: Literal["personal", "general"] = Field(
        "personal",
        description="Personal messages are restricted to positive numeric private chat IDs"
    )
    idempotency_key: Optional[str] = Field(
        None,
        min_length=1,
        max_length=64,
        description="Stable key reused for retries of the same notification event",
    )

class SendMessageResponse(BaseModel):
    ok: bool
    message_id: Optional[int] = None
    chat_id: Union[int, str]
    detail: Optional[str] = None
