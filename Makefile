# Утилиты разработки для микросервисного стека.
# Запуск: make <цель> из корня репозитория.
#
# Консьюмеры RabbitMQ живут в -cli контейнерах под supervisord:
# перезапуск консьюмера = restart его контейнера (make restart SVC=<svc>-cli).

COMPOSE    := docker compose -f docker/docker-compose.yml
# Сервисы, чьи тесты прогоняются в их контейнерах (fpm).
TEST_SERVICES := order payment billing price inventory cart auth catalogue ws-gateway

.PHONY: up down build ps logs restart test seed gateway-test verify

## Поднять весь стек (пересборка образов + старт).
up:
	$(COMPOSE) up -d --build

## Остановить стек (контейнеры, volumes сохраняются).
down:
	$(COMPOSE) down

## Только пересобрать образы (без перезапуска).
build:
	$(COMPOSE) build

## Состояние контейнеров.
ps:
	$(COMPOSE) ps

## Хвост логов всех контейнеров.
logs:
	$(COMPOSE) logs -f

## Перезапустить сервис/контейнер. Пример: make restart SVC=order-cli
restart:
	@[ -n "$(SVC)" ] || (echo "Укажите SVC, напр. make restart SVC=order-cli" && exit 1)
	$(COMPOSE) restart $(SVC)

## Прогнать тесты всех сервисов в их контейнерах (fpm). Продолжает при падении, в конце — код ответа всего прогона.
test:
	@fail=0; \
	for s in $(TEST_SERVICES); do \
		echo "=== $$s ==="; \
		if $(COMPOSE) exec -T $$s-fpm sh -c 'test -f bin/console'; then \
			echo "--- symfony: bin/phpunit"; \
			$(COMPOSE) exec -T $$s-fpm sh -c "rm -rf var/cache/test && su -s /bin/sh www-data -c 'APP_ENV=test php bin/phpunit'" || fail=1; \
		else \
			echo "--- laravel: artisan test"; \
			$(COMPOSE) exec -T $$s-fpm sh -c "php artisan optimize:clear >/dev/null 2>&1 || true; APP_ENV=testing php artisan test" || fail=1; \
		fi; \
	done; \
	exit $$fail

## Сид БД: price -> inventory -> order -> payment -> billing (идемпотентно).
seed:
	@fail=0; \
	for p in price-fpm:PriceSeeder inventory-fpm:InventorySeeder order-fpm:OrderSeeder payment-fpm:PaymentSeeder billing-fpm:BillingSeeder; do \
		s=$${p%%:*}; \
		seeder=$${p##*:}; \
		echo "=== $$s ==="; \
		$(COMPOSE) exec -T $$s php artisan db:seed --class=$$seeder --force || fail=1; \
	done; \
	exit $$fail

## Проверка маршрутов, которые отдаёт gateway (ожидается 11 PASS).
gateway-test:
	bash infra/traefik/gateway-test.sh

## Полная проверка стека: тесты в контейнерах -> сид -> gateway-тест.
verify: test seed gateway-test
	@echo "=== verify: OK ==="
