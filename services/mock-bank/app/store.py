from dataclasses import dataclass
from decimal import Decimal
from enum import StrEnum
from random import randint


class PaymentStatus(StrEnum):
    PENDING = "pending"
    SUCCEEDED = "succeeded"
    FAILED = "failed"
    REFUNDED = "refunded"


@dataclass
class Account:
    id: int
    owner: str
    currency: str
    balance: int


@dataclass
class Card:
    id: int
    account_id: int
    number: str
    blocked: bool = False


@dataclass
class Payment:
    id: int
    order_id: int
    amount: int
    currency: str
    account_id: int
    webhook_url: str
    status: PaymentStatus


@dataclass
class Transfer:
    id: int
    from_account_id: int
    to_account_id: int
    amount: int


def rub_to_cop(decimal: Decimal) -> int:
    return int((decimal * 100).quantize(Decimal("1")))


def cop_to_rub(copecks: int) -> Decimal:
    return Decimal(copecks) / 100


def account_to_out(account: Account) -> dict:
    return {
        "id": account.id,
        "owner": account.owner,
        "currency": account.currency,
        "balance": cop_to_rub(account.balance),
    }


def card_to_out(card: Card) -> dict:
    return {
        "id": card.id,
        "account_id": card.account_id,
        "number": card.number,
        "blocked": card.blocked,
    }


def transfer_to_out(transfer: Transfer) -> dict:
    return {
        "id": transfer.id,
        "from_account_id": transfer.from_account_id,
        "to_account_id": transfer.to_account_id,
        "amount": cop_to_rub(transfer.amount),
    }


class Store:
    def __init__(self) -> None:
        self._accounts: dict[int, Account] = {}
        self._cards: dict[int, Card] = {}
        self._payments: dict[int, Payment] = {}
        self._transfers: dict[int, Transfer] = {}
        self._next_id = 1

    def _new_id(self) -> int:
        new_id = self._next_id
        self._next_id += 1
        return new_id

    def create_account(
        self, owner: str, currency: str, initial_balance: Decimal
    ) -> Account:
        account = Account(
            id=self._new_id(),
            owner=owner,
            currency=currency,
            balance=rub_to_cop(initial_balance),
        )
        self._accounts[account.id] = account
        return account

    def get_account(self, account_id: int) -> Account:
        return self._accounts[account_id]

    def get_accounts(self) -> list[Account]:
        return list(self._accounts.values())

    def create_card(self, account_id: int) -> Card:
        self.get_account(account_id)
        card = Card(
            id=self._new_id(),
            account_id=account_id,
            number="".join(str(randint(0, 9)) for _ in range(16)),
        )
        self._cards[card.id] = card
        return card

    def block_card(self, card_id: int) -> Card:
        card = self._cards[card_id]
        card.blocked = True
        return card

    def unblock_card(self, card_id: int) -> Card:
        card = self._cards[card_id]
        card.blocked = False
        return card

    def get_cards(self) -> list[Card]:
        return list(self._cards.values())

    def get_card(self, card_id: int) -> Card:
        return self._cards[card_id]

    def create_payment(
        self,
        order_id: int,
        amount: Decimal,
        currency: str,
        account_id: int,
        webhook_url: str,
        forced_status: PaymentStatus | None = None,
    ) -> tuple[Payment, PaymentStatus]:
        account = self.get_account(account_id)
        amount_cop = rub_to_cop(amount)

        if forced_status == PaymentStatus.FAILED or account.balance < amount_cop:
            status = PaymentStatus.FAILED
        else:
            account.balance -= amount_cop
            status = PaymentStatus.SUCCEEDED

        payment = Payment(
            id=self._new_id(),
            order_id=order_id,
            amount=amount_cop,
            currency=currency,
            account_id=account_id,
            webhook_url=webhook_url,
            status=status,
        )

        self._payments[payment.id] = payment
        return payment, status

    def get_payment(self, payment_id: int) -> Payment:
        return self._payments[payment_id]

    def refund_payment(self, payment_id: int) -> Payment:
        payment = self._payments[payment_id]
        if payment.status == PaymentStatus.SUCCEEDED:
            account = self.get_account(payment.account_id)
            account.balance += payment.amount
            payment.status = PaymentStatus.REFUNDED
        return payment

    def transfer(
        self, from_account_id: int, to_account_id: int, amount: Decimal
    ) -> Transfer:
        amount_cop = rub_to_cop(amount)
        from_account = self.get_account(from_account_id)
        to_account = self.get_account(to_account_id)

        if from_account.balance < amount_cop:
            raise ValueError("Insufficient funds")

        from_account.balance -= amount_cop
        to_account.balance += amount_cop

        transfer = Transfer(
            id=self._new_id(),
            from_account_id=from_account_id,
            to_account_id=to_account_id,
            amount=amount_cop,
        )

        self._transfers[transfer.id] = transfer
        return transfer
