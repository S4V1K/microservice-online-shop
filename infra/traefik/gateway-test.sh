#!/usr/bin/env bash
set -u

BASE=http://localhost:8080
pass=0
fail=0
trap 'rm -f /tmp/gw_body.$$' EXIT

check() { # $1 имя, $2 путь, $3 ожидаемый код, $4 маркер (пусто — не проверять)
    local code
    code=$(curl -sS -o /tmp/gw_body.$$ -w '%{http_code}' "$BASE$2")
    if [ "$code" != "$3" ]; then
        echo "FAIL [$1] http=$code (ожидалось $3)"
        cat /tmp/gw_body.$$ >&2
        fail=$((fail + 1))
        return
    fi
    if [ -n "$4" ] && ! grep -q "$4" /tmp/gw_body.$$; then
        echo "FAIL [$1] нет маркера '$4'"
        cat /tmp/gw_body.$$ >&2
        fail=$((fail + 1))
        return
    fi
    echo "PASS [$1]"
    pass=$((pass + 1))
}

check "price" "/api/v1/price" 200 "unit_price"
check "catalogue" "/api/v1/catalogue/categories" 200 ""
check "order-index" "/api/v1/order" 200 "saga_state"
check "order-0" "/api/v1/order/0" 200 ""                   # после make seed; маркер не нужен
check "orders-0-receipt" "/api/v1/orders/0/receipt" 200 "" # граница: иначе был бы Order-ответ
check "stock" "/api/v1/stock" 200 "low_stock_at"
check "payment-0" "/api/v1/payment/0" 200 ""
check "users-receipts" "/api/v1/users/1/receipts" 200 "receipt_id"
check "receipts-0" "/api/v1/receipts/0" 200 ""
check "cart-1" "/api/v1/cart/1" 200 "items"
check "auth-1" "/api/v1/auth/me" 401 ""

code=$(curl -sS -o /tmp/gw_body.$$ -w '%{http_code}' "$BASE/api/v1/does-not-exist")
if [ "$code" != "404" ]; then
    echo "FAIL [negative] http=$code (ожидалось 404 от traefik)"
elif grep -q '"message"' /tmp/gw_body.$$; then
    echo "FAIL [negative] 404 пришёл от Laravel — маршрут утёк в сервис"
else
    echo "PASS [negative] 404 от traefik"
    pass=$((pass + 1))
fi

echo "---"
echo "PASS=$pass FAIL=$fail"
[ "$fail" -eq 0 ] # exit-код для Makefile
