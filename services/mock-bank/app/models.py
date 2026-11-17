from decimal import Decimal
from pydantic import BaseModel, Field
from .store import PaymentStatus


class AccountCreate(BaseModel):
    owner: str = Field(min_length=1)
    currency: str = "ROUBLES"
    initial_balance: Decimal = Field(ge=0)


class AccountOut(BaseModel):
    id: int
    owner: str
    currency: str
    balance: Decimal


class CardOut(BaseModel):
    id: int
    account_id: int
    number: str
    blocked: bool


class PaymentCreate(BaseModel):
    order_id: int
    amount: Decimal = Field(gt=0)
    currency: str = "ROUBLES"
    account_id: int
    webhook_url: str
    status: PaymentStatus | None = None  # для теста "failed"


class PaymentOut(BaseModel):
    payment_id: int
    status: PaymentStatus


class TransferCreate(BaseModel):
    from_account_id: int
    to_account_id: int
    amount: Decimal = Field(gt=0)


class WebhookPayload(BaseModel):
    id: int
    status: PaymentStatus


class TransferOut(BaseModel):
    id: int
    from_account_id: int
    to_account_id: int
    amount: Decimal
