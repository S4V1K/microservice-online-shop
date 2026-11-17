from fastapi import BackgroundTasks, FastAPI, HTTPException

from .store import Store, PaymentStatus, account_to_out, card_to_out, transfer_to_out
from contextlib import asynccontextmanager
from . import models
from .webhook import send_webhook
from decimal import Decimal


store = Store()


@asynccontextmanager
async def lifespan(app):
    if len(store.get_accounts()) == 0:
        store.create_account("seed-account", "ROUBLES", Decimal(9000))
    yield


app = FastAPI(title="Mock Bank", lifespan=lifespan)


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/api/accounts", status_code=201)
def create_account(payload: models.AccountCreate) -> models.AccountOut:
    account = store.create_account(
        payload.owner, payload.currency, payload.initial_balance
    )
    return models.AccountOut(**account_to_out(account))


@app.get("/api/accounts/{account_id}")
def get_account(account_id: int) -> models.AccountOut:
    try:
        account = store.get_account(account_id)
    except KeyError:
        raise HTTPException(status_code=404, detail="Account not found")
    return models.AccountOut(**account_to_out(account))


@app.post("/api/payments", status_code=201)
def create_payment(
    payload: models.PaymentCreate, background_tasks: BackgroundTasks
) -> models.PaymentOut:
    payment, status = store.create_payment(
        payload.order_id,
        payload.amount,
        payload.currency,
        payload.account_id,
        payload.webhook_url,
        payload.status,
    )
    background_tasks.add_task(
        send_webhook,
        payment.webhook_url,
        models.WebhookPayload(id=payment.id, status=status),
    )
    return models.PaymentOut(payment_id=payment.id, status=payment.status)


@app.get("/api/accounts")
def list_accounts() -> list[models.AccountOut]:
    return [
        models.AccountOut(**account_to_out(account)) for account in store.get_accounts()
    ]


@app.post("/api/accounts/{account_id}/cards", status_code=201)
def create_card(account_id: int) -> models.CardOut:
    try:
        card = store.create_card(account_id)
    except KeyError:
        raise HTTPException(status_code=404, detail="Account not found")
    return models.CardOut(**card_to_out(card))


@app.get("/api/cards/{card_id}")
def get_card(card_id: int) -> models.CardOut:
    try:
        card = store.get_card(card_id)
    except KeyError:
        raise HTTPException(status_code=404, detail="Card not found")
    return models.CardOut(**card_to_out(card))


@app.post("/api/cards/{card_id}/block")
def block_card(card_id: int) -> models.CardOut:
    try:
        card = store.block_card(card_id)
    except KeyError:
        raise HTTPException(status_code=404, detail="Card not found")
    return models.CardOut(**card_to_out(card))


@app.get("/api/cards")
def list_cards() -> list[models.CardOut]:
    return [models.CardOut(**card_to_out(card)) for card in store.get_cards()]


@app.get("/api/payments/{payment_id}")
def get_payment(payment_id: int) -> models.PaymentOut:
    try:
        payment = store.get_payment(payment_id)
    except KeyError:
        raise HTTPException(status_code=404, detail="Payment not found")
    return models.PaymentOut(payment_id=payment.id, status=payment.status)


@app.post("/api/payments/{payment_id}/refund")
def refund_payment(payment_id: int) -> models.PaymentOut:
    try:
        payment = store.refund_payment(payment_id)
    except KeyError:
        raise HTTPException(status_code=404, detail="Payment not found")

    return models.PaymentOut(payment_id=payment.id, status=payment.status)


@app.post("/api/transfers", status_code=201)
def transfer(payload: models.TransferCreate) -> models.TransferOut:
    try:
        transfer = store.transfer(
            payload.from_account_id, payload.to_account_id, payload.amount
        )
    except KeyError:
        raise HTTPException(status_code=404, detail="Account not found")
    except ValueError:
        raise HTTPException(status_code=400, detail="Not enough money")

    return models.TransferOut(**transfer_to_out(transfer))
