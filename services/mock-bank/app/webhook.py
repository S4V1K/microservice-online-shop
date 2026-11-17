from httpx import AsyncClient
from .models import WebhookPayload


async def send_webhook(url: str, payload: WebhookPayload) -> None:
    async with AsyncClient() as client:
        try:
            await client.post(url, json=payload.model_dump(), timeout=5.0)
        except Exception:
            pass  # тихий сбой: банк не падает, если payment недоступен
