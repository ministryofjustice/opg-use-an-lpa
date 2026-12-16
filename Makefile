NOTIFY ?= @export NOTIFY_API_KEY=$(shell aws-vault exec ual-dev -- aws secretsmanager get-secret-value --secret-id notify-api-key | jq -r .'SecretString')
ECR_LOGIN ?= @aws-vault exec management -- aws ecr get-login-password --region eu-west-1 | docker login --username AWS --password-stdin 311462405659.dkr.ecr.eu-west-1.amazonaws.com
SM_PATH := mock-integrations/secrets-manager/
PO_FILES := $(wildcard service-front/app/languages/*/LC_MESSAGES/messages.po)
MO_FILES := $(PO_FILES:.po=.mo)

COMPOSE_V2 = $(shell docker compose &> /dev/null; echo $$?)
ifeq ($(COMPOSE_V2),0)
CMD := docker compose
endif
CMD ?= docker-compose

COMPOSE = $(CMD) -f docker-compose.yml -f docker-compose.dependencies.yml
TEST_COMPOSE = $(CMD) -f docker-compose.yml -f docker-compose.dependencies.yml
up build: lambda_build
OVERRIDE := $(shell find . -name "docker-compose.override.yml")
ifdef OVERRIDE
COMPOSE := $(COMPOSE) -f docker-compose.override.yml
TEST_COMPOSE := $(TEST_COMPOSE) -f docker-compose.override.yml
endif

up: $(SM_PATH)private_key.pem $(SM_PATH)public_key.pem $(MO_FILES)
	@echo "Logging into ECR..."
	$(ECR_LOGIN)
	@echo "Getting Notify API Key..."
	$(NOTIFY) && $(COMPOSE) up -d --remove-orphans $(filter-out $@,$(MAKECMDGOALS))
.PHONY: up

lambda_build:
	$(COMPOSE) build upload-stats-lambda unused-accounts-lambda event-receiver-image
.PHONY: lambda_build

lambda_deploy:
	$(COMPOSE) run --rm --no-deps lambda-deploy
.PHONY: lambda_deploy

lambda_invoke:
	@test -n "$(function)" || (echo "Set function=upload-statistics, unused-accounts or event-receiver"; exit 1)
	$(COMPOSE) run --rm --no-deps --entrypoint python lambda-deploy /opt/local/lambda_tools.py invoke "$(function)" '$(or $(payload),{})'
.PHONY: lambda_invoke

lambda_logs:
	@test -n "$(function)" || (echo "Set function=upload-statistics, unused-accounts or event-receiver"; exit 1)
	$(COMPOSE) run --rm --no-deps --entrypoint python lambda-deploy /opt/local/lambda_tools.py logs "$(function)"
.PHONY: lambda_logs

stop:
	$(COMPOSE) stop $(filter-out $@,$(MAKECMDGOALS))
.PHONY: stop

exec:
	$(COMPOSE) exec $(filter-out $@,$(MAKECMDGOALS))
.PHONY: exec

run:
	$(COMPOSE) run $(filter-out $@,$(MAKECMDGOALS))
.PHONY: run

pull:
	@echo "Logging into ECR..."
	$(ECR_LOGIN)
	$(COMPOSE) pull
.PHONY: pull

build:
	$(COMPOSE) build $(filter-out $@,$(MAKECMDGOALS))
.PHONY: build

build_frontend_assets:
	$(COMPOSE) run --rm npm run build
.PHONY: build_frontend_assets

rebuild:
	$(COMPOSE) --profile "*" build --no-cache $(filter-out $@,$(MAKECMDGOALS))
.PHONY: rebuild

reset:
	rm -R service-front/app/vendor service-api/app/vendor tests/smoke/vendor || true
	rm $(MO_FILES) || true
	$(MAKE) rebuild
	$(MAKE) pull
	$(MAKE) composer_install
	$(MAKE) compile_translations
.PHONY: reset

down:
	$(COMPOSE) --profile "*" down --remove-orphans $(filter-out $@,$(MAKECMDGOALS))
.PHONY: down

destroy:
	$(COMPOSE) --profile "*" down -v --rmi all --remove-orphans
.PHONY: destroy

ps:
	$(COMPOSE) ps
.PHONY: ps

logs:
	$(COMPOSE) logs -t -f $(filter-out $@,$(MAKECMDGOALS))
.PHONY: logs

update_mock:
	@echo "Merging Swagger Documents..."
	./mock-integrations/opg-data-lpa/merge.sh
	./mock-integrations/image-request-handler/update.sh
	./mock-integrations/lpa-data-store/update.sh
	@echo "Restarting data-lpa API..."
	$(COMPOSE) restart api-gateway mock-data-lpa mock-image-request-handler mock-lpa-data-store
.PHONY: update_mock

seed:
	$(COMPOSE) up -d api-seeding
.PHONY: seed

unit_test: unit_test_viewer_app unit_test_actor_app unit_test_javascript unit_test_api_app
.PHONY: unit_test

unit_test_viewer_app:
	$(COMPOSE) run --rm viewer-app /app/vendor/bin/phpunit
.PHONY: unit_test_viewer_app

unit_test_actor_app:
	$(COMPOSE) run --rm actor-app /app/vendor/bin/phpunit
.PHONY: unit_test_actor_app

unit_test_javascript:
	$(COMPOSE) run --rm npm test
.PHONY: unit_test_actor_app

unit_test_api_app:
	$(COMPOSE) run --rm api-app /app/vendor/bin/phpunit --testsuite unit
.PHONY: unit_test_api_app

smoke_tests:
	$(COMPOSE) -f tests/smoke/docker-compose.smoke.yml --env-file tests/smoke/.env run --rm smoke-tests vendor/bin/behat $(filter-out $@,$(MAKECMDGOALS))
.PHONY: smoke_tests

enable_development_mode:
	$(COMPOSE) run --rm front-composer development-enable
	$(COMPOSE) run --rm api-composer development-enable
.PHONY: enable_development_mode

generate_event_receiver_mocks:
	(cd lambda-functions/event-receiver; go tool mockery)

development_mode: enable_development_mode clear_config_cache
.PHONY: development_mode

composer_install:
	$(COMPOSE) run --rm front-composer install --prefer-dist --no-interaction --no-scripts --optimize-autoloader
	$(COMPOSE) run --rm api-composer install --prefer-dist --no-interaction --no-scripts --optimize-autoloader
	$(COMPOSE) -f tests/smoke/docker-compose.smoke.yml run --rm smoke-tests-composer install --prefer-dist --no-interaction --no-scripts --optimize-autoloader
.PHONY: composer_install

run_front_composer:
	$(COMPOSE) run --rm front-composer $(filter-out $@,$(MAKECMDGOALS))
.PHONY: run_front_composer

run_api_composer:
	$(COMPOSE) run --rm api-composer $(filter-out $@,$(MAKECMDGOALS))
.PHONY: run_api_composer

run_smoke_composer:
	$(COMPOSE) -f tests/smoke/docker-compose.smoke.yml run --rm smoke-tests-composer $(filter-out $@,$(MAKECMDGOALS))
.PHONY: run_smoke_composer

run_front_composer_update:
	$(COMPOSE) run --rm front-composer update
.PHONY: run_front_composer_update

run_front_npm_update:
	$(COMPOSE) run --rm npm -- update
.PHONY: run_front_npm_update

run_api_composer_update:
	$(COMPOSE) run --rm api-composer update
.PHONY: run_api_composer_update

run_smoke_composer_update:
	$(COMPOSE) -f tests/smoke/docker-compose.smoke.yml run --rm smoke-tests-composer update
.PHONY: run_smoke_composer_update

run_update: run_front_composer_update run_front_npm_update run_api_composer_update run_smoke_composer_update
.PHONY: run_update

emit_event: # publish an EventBridge event e.g. emit_event eventType=lpa-access-granted payload=4UX3.json
	@[ "${eventType}" ] || ( echo "Please set eventType to the fixture folder name"; exit 1 )
	@[ "${payload}" ] || ( echo "Please set payload"; exit 1 )

	@payload=$$(cat "mock-integrations/events/$(eventType)/$(payload)") && \
		$(COMPOSE) run --rm --no-deps --entrypoint python lambda-deploy /opt/local/emit_event.py "$$payload"
.PHONY: emit_event

clear_config_cache:
	$(COMPOSE) exec viewer-app rm -f /tmp/config-cache.php
	$(COMPOSE) exec actor-app rm -f /tmp/config-cache.php
	$(COMPOSE) exec api-app rm -f /tmp/config-cache.php
.PHONY: clear_config_cache

compile_translations: $(MO_FILES)
.PHONY: compile_translations

$(MO_FILES): %.mo: %.po
	@msgfmt -o "$@" "$<"

$(SM_PATH)private_key.pem $(SM_PATH)public_key.pem:
	@mkdir -p $(SM_PATH)
	@openssl genpkey -algorithm RSA -out $(SM_PATH)private_key.pem -pkeyopt rsa_keygen_bits:2048
	@openssl rsa -pubout -in $(SM_PATH)private_key.pem -out $(SM_PATH)public_key.pem

playwright-test: ##@playright Runs playwright tests suite.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm playwright-tests test
.PHONY: playwright-test

playwright-test-use-an-lpa: ##@playwright Runs Use an LPA playwright tests against the local stack.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm playwright-tests test:use-an-lpa
.PHONY: playwright-test-use-an-lpa

playwright-report: ##@playwright Shows report of last run in the browser.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm -p 9323:9323 playwright-tests show-report
.PHONY: playwright-report

playwright-lint: ##@playwright Runs eslint on all tests.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm playwright-tests lint
.PHONY: playwright-lint

playwright-lint-fix: ##@playwright Runs eslint on all tests and fixes any fixable issues.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm playwright-tests lint-fix
.PHONY: playwright-lint-fix

playwright-ui: ##@playwright Runs tests in UI interface for debugging.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm -p 9525:9525 playwright-tests ui
.PHONY: playwright-ui

playwright-check-format: ##@playwright Checks formatting of tests.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm playwright-tests check-format
.PHONY: playwright-check-format

playwright-format: ##@playwright Formats the tests.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm playwright-tests format
.PHONY: playwright-format

playwright-typecheck: ##@playwright Typechecks the tests.
	$(COMPOSE) build playwright-tests
	$(COMPOSE) run --rm playwright-tests typecheck
.PHONY: playwright-typecheck

# empty target to stop additional arguments from calling
%:
	@true
