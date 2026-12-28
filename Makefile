# 📘 PDP: run `make` to list every command
SHELL := /bin/bash
.DEFAULT_GOAL := help
.SILENT:

# The Docker environment: development, staging or production
ENV ?= development
ENVS := development staging production

# The env file of ENV: .env for development, .env.staging or .env.production
ENV_FILE = $(if $(filter development,$(ENV)),.env,.env.$(ENV))

# The host user: development containers run as it, so the files they write stay yours
export HOST_UID ?= $(shell id -u)
export HOST_GID ?= $(shell id -g)

# The service shell and exec open
SERVICE ?= php

# The services whose images CI pushes; a deploy pulls these and leaves the database image alone
APP_SERVICES := php nginx

# The database service that db-dump and db-restore reach
DB_SERVICE := mysql

# Docker Compose with the env file and the overlay of the environment
COMPOSE = docker compose --env-file $(ENV_FILE) -f compose.yaml -f docker/$(ENV).yaml

# The smoke test: the staging overlay, built locally, in a project and with settings of its own
SMOKE_ENV := .env.smoke
SMOKE = IMAGE_TAG=smoke ENV_FILE=$(SMOKE_ENV) docker compose --env-file $(SMOKE_ENV) -f compose.yaml -f docker/staging.yaml -p pdp-smoke

# The release version: the short commit, or dev outside Git
VERSION ?= $(shell git rev-parse --short HEAD 2>/dev/null || echo dev)

# Colours and emoji, off with NO_COLOR=1 or when the output is not a terminal
ifeq ($(NO_COLOR)$(shell [ -t 2 ] || echo pipe),)
  B := \033[1m
  D := \033[2m
  R := \033[31m
  G := \033[32m
  Y := \033[33m
  C := \033[36m
  X := \033[0m
endif

# Status lines: a step, a success, a warning and a failure that stops make
step = printf "\n$(B)$(C)▶ %s$(X)\n" "$(1)"
ok = printf "$(G)✅ %s$(X)\n" "$(1)"
warn = printf "$(Y)⚠️  %s$(X)\n" "$(1)"
fail = { printf "$(R)❌ %s$(X)\n" "$(1)"; exit 1; }

# Colours the environment tags of the help
tags = gsub(/\[DEV\]/, "$(G)[DEV]$(X)", s); gsub(/\[STAGE\]/, "$(Y)[STAGE]$(X)", s); gsub(/\[PROD\]/, "$(R)[PROD]$(X)", s)

##@ 📖 Help

help: ## 📖 Show every command
	printf "\n$(B)📘 PDP$(X) $(D)make <command>$(X)   $(G)[DEV]$(X) $(D)development$(X)  $(Y)[STAGE]$(X) $(D)staging$(X)  $(R)[PROD]$(X) $(D)production$(X)\n"
	awk 'BEGIN {FS = ":.*## "} \
	  /^##@/ {s = substr($$0, 5); $(tags); printf "\n$(B)%s$(X)\n", s} \
	  /^[a-zA-Z0-9_-]+:.*## / {s = $$2; $(tags); printf "  $(C)%-15s$(X) %s\n", $$1, s}' $(MAKEFILE_LIST)
	printf "\n$(D)Examples: make setup · make dev-up · make check · make smoke · make prod-deploy$(X)\n\n"

##@ 🧰 Setup

setup: env ## 🧰 Everything for the first run: the env file
	$(call ok,Ready. Next: make dev-up)

env: env-guard ## 🔐 Create the env file of ENV from .env.example if it is missing
	if [ -f "$(ENV_FILE)" ]; then $(call ok,$(ENV_FILE) already exists); \
	else $(MAKE) --no-print-directory env-file ENV=$(ENV) && $(call ok,Created $(ENV_FILE) from .env.example); fi

doctor: ## 🩺 Check Docker, Compose and the env file
	$(call step,Checking the tools)
	printf "  %-10s %s\n" "Docker" "$$(docker --version 2>/dev/null | cut -d, -f1 | sed 's/Docker version //' || echo missing)" "Compose" "$$(docker compose version --short 2>/dev/null || echo missing)"
	docker info >/dev/null 2>&1 && $(call ok,Docker is running) || $(call warn,Docker is not running)
	[ -f .env ] && $(call ok,.env exists) || $(call warn,.env is missing: run make env)

##@ 🛠️  [DEV] Development: PHP-FPM, nginx, Vite and phpMyAdmin in Docker with hot reload

dev-up: ## 🚀 [DEV] Build, migrate and start on http://localhost:8080
	$(MAKE) --no-print-directory up ENV=development

dev-down: ## 🛑 [DEV] Stop the development containers
	$(MAKE) --no-print-directory down ENV=development

dev-logs: ## 📜 [DEV] Follow the logs, all or of one service: make dev-logs S=mysql
	$(MAKE) --no-print-directory logs ENV=development

dev-ps: ## 📋 [DEV] Show the state and health of the development containers
	$(MAKE) --no-print-directory ps ENV=development

dev-shell: ## 🐚 [DEV] Open a shell in the development app container
	$(MAKE) --no-print-directory shell ENV=development

dev-clean: ## 🧹 [DEV] Remove the development containers, volumes and images (data loss)
	$(MAKE) --no-print-directory docker-clean ENV=development

artisan: ## ⚡ [DEV] Run an artisan command: make artisan CMD="route:list"
	$(COMPOSE) exec php php artisan $(CMD)

seed: ## 🌱 [DEV] Load the example data
	$(MAKE) --no-print-directory exec ENV=development CMD="php artisan db:seed"

##@ ✅ Quality

lint: ## 🔍 Run ESLint and check the formatting with Prettier
	$(MAKE) --no-print-directory run ENV=development CMD="sh -c 'npx eslint . && npm run format:check'"

typecheck: ## 🧠 Check the types with vue-tsc
	$(MAKE) --no-print-directory run ENV=development CMD="sh -c 'php artisan wayfinder:generate --with-form >/dev/null && npx vue-tsc --noEmit'"

test: ## 🧪 Build the assets the pages need and run PHPUnit on SQLite in memory
	$(MAKE) --no-print-directory run ENV=development CMD="sh -c 'php artisan config:clear && npm run build && vendor/bin/phpunit'"

check: lint typecheck test ## ✅ Lint, types and tests
	$(call ok,All checks passed)

smoke: network ## 🧪 Build the staging images, migrate, start and probe them in a project of their own
	$(call step,Smoke-testing the staging images)
	grep -v '^COMPOSE_FILE=' .env.example > $(SMOKE_ENV); echo "APP_KEY=base64:$$(head -c 32 /dev/urandom | base64)" >> $(SMOKE_ENV)
	trap 'status=$$?; [ $$status -eq 0 ] || $(SMOKE) logs --tail 50; $(SMOKE) down -v >/dev/null 2>&1; rm -f $(SMOKE_ENV); exit $$status' EXIT; \
	set -e; \
	$(SMOKE) --profile tools build; \
	$(SMOKE) run --rm migrate; \
	$(SMOKE) up -d --wait; \
	$(SMOKE) exec -T nginx wget -q -O - http://127.0.0.1:8080/api/health | grep -q '"status":"ok"'; \
	$(SMOKE) exec -T nginx wget -q -O - http://127.0.0.1:8080/login | grep -q 'id="app"'; \
	$(call ok,The staging images build and answer after migrating)

# The smoke test joins the external network of the shared Traefik, so it has to exist
network:
	docker network inspect pdp_web >/dev/null 2>&1 || docker network create pdp_web >/dev/null

##@ 🧪 [STAGE] Staging: the images CI pushed, behind Traefik

stage-deploy: ## 🏁 [STAGE] Pull the images, migrate, then restart
	$(MAKE) --no-print-directory deploy ENV=staging

stage-migrate: ## 🗄️  [STAGE] Apply pending migrations
	$(MAKE) --no-print-directory migrate ENV=staging

stage-logs: ## 📜 [STAGE] Follow the logs of the staging containers
	$(MAKE) --no-print-directory logs ENV=staging

stage-ps: ## 📋 [STAGE] Show the state and health of the staging containers
	$(MAKE) --no-print-directory ps ENV=staging

stage-down: ## 🛑 [STAGE] Stop the staging containers
	$(MAKE) --no-print-directory down ENV=staging

##@ 🚀 [PROD] Production: the images CI pushed, behind Traefik

prod-deploy: ## 🏁 [PROD] Pull the images, migrate, then restart (asks first)
	$(MAKE) --no-print-directory deploy ENV=production

prod-migrate: ## 🗄️  [PROD] Apply pending migrations (asks first)
	$(MAKE) --no-print-directory migrate ENV=production

prod-logs: ## 📜 [PROD] Follow the logs of the production containers
	$(MAKE) --no-print-directory logs ENV=production

prod-ps: ## 📋 [PROD] Show the state and health of the production containers
	$(MAKE) --no-print-directory ps ENV=production

prod-down: ## 🛑 [PROD] Stop the production containers (asks first)
	$(MAKE) --no-print-directory down ENV=production

##@ 🐳 Docker for any ENV (ENV=development, staging or production)

# Stops when ENV is not one of ENVS
env-guard:
	$(if $(filter $(ENV),$(ENVS)),,$(call fail,ENV must be one of: $(ENVS)))

# Writes the env file of ENV from .env.example with a fresh APP_KEY; COMPOSE_FILE is only for development
env-file: env-guard
	if [ "$(ENV)" = development ]; then cp .env.example "$(ENV_FILE)"; \
	else grep -v '^COMPOSE_FILE=' .env.example > "$(ENV_FILE)"; fi
	sed -i.bak "s|^APP_KEY=.*|APP_KEY=base64:$$(head -c 32 /dev/urandom | base64)|" "$(ENV_FILE)" && rm -f "$(ENV_FILE).bak"
	chmod 600 "$(ENV_FILE)"

# Creates the env file on first use; staging and production stop so it can be filled in
docker-env: env-guard
	if [ ! -f "$(ENV_FILE)" ]; then \
	  $(MAKE) --no-print-directory env-file ENV=$(ENV); \
	  if [ "$(ENV)" = development ]; then $(call warn,Created .env from .env.example); \
	  else $(call warn,Created $(ENV_FILE) from .env.example: set real values and run it again) && exit 1; fi; \
	fi

# Asks before changing production; YES=1 answers for scripts
confirm:
	if [ "$(ENV)" = production ] && [ "$(YES)" != 1 ]; then \
	  read -r -p "⚠️  This changes production. Type yes to continue: " answer; \
	  [ "$$answer" = yes ] || $(call fail,Cancelled); \
	fi

up: env-guard docker-env ## 🐳 Start ENV: development builds and migrates first
	if [ "$(ENV)" = development ]; then \
	  $(call step,Building and migrating $(ENV)); $(COMPOSE) build && $(COMPOSE) run --rm --no-deps php sh -c 'rm -f bootstrap/cache/*.php' && $(COMPOSE) run --rm migrate && $(COMPOSE) up -d --renew-anon-volumes && \
	  $(call ok,$(ENV) is running: make logs ENV=$(ENV)); \
	else \
	  $(call step,Starting $(ENV)); $(COMPOSE) up -d --wait && $(call ok,$(ENV) is running); \
	fi

down: env-guard confirm ## 🛑 Stop ENV and remove its containers
	$(COMPOSE) down
	$(call ok,$(ENV) stopped)

deploy: env-guard docker-env confirm ## 🏁 Pull the images, migrate, then restart ENV; a failed migration keeps the old release up
	$(call step,Deploying $${IMAGE_TAG:-the tag of $(ENV_FILE)} to $(ENV))
	$(COMPOSE) pull $(APP_SERVICES)
	$(COMPOSE) run --rm migrate
	$(COMPOSE) up -d --wait
	docker image prune -f >/dev/null
	$(call ok,$(ENV) is live)

migrate: env-guard docker-env confirm ## 🗄️  Apply pending migrations in ENV
	$(COMPOSE) run --rm migrate

logs: env-guard ## 📜 Follow the logs of ENV, all or of the services in S
	$(COMPOSE) logs -f --tail=100 $(S)

ps: env-guard ## 📋 Show the containers of ENV and their health
	$(COMPOSE) ps

shell: env-guard ## 🐚 Open a shell in the running container of SERVICE in ENV
	$(COMPOSE) exec $(SERVICE) sh

# Runs CMD in the running app container of ENV
exec: env-guard
	$(COMPOSE) exec $(SERVICE) $(CMD)

# Runs CMD in a fresh app container of ENV, without its dependencies
run: env-guard docker-env
	$(COMPOSE) build $(SERVICE)
	$(COMPOSE) run --rm --no-deps $(SERVICE) $(CMD)

config: env-guard docker-env ## 🧾 Print the merged Compose configuration of ENV
	$(COMPOSE) config

configs: ## 🧾 Validate the Compose configuration of every environment
	trap 'rm -f $(SMOKE_ENV)' EXIT; \
	grep -v '^COMPOSE_FILE=' .env.example > $(SMOKE_ENV); echo "APP_KEY=base64:$$(head -c 32 /dev/urandom | base64)" >> $(SMOKE_ENV); \
	for env in $(ENVS); do ENV_FILE=$(SMOKE_ENV) $(MAKE) --no-print-directory config ENV=$$env ENV_FILE=$(SMOKE_ENV) >/dev/null || exit 1; done
	$(call ok,Every environment has a valid Compose configuration)

docker-clean: env-guard confirm ## 🧹 Remove the containers, volumes and images of ENV (data loss)
	$(COMPOSE) down --rmi local --volumes --remove-orphans
	$(call ok,$(ENV) cleaned up)

##@ 💾 Database backups for any ENV (the stack of ENV must be running)

db-dump: env-guard docker-env ## 💾 Dump the database of ENV into backups/<env>-<time>.sql.gz
	mkdir -p backups
	file="backups/$(ENV)-$$(date -u +%Y%m%d-%H%M%S).sql.gz"; \
	set -o pipefail; \
	if (umask 077; $(COMPOSE) exec -T $(DB_SERVICE) sh -c 'MYSQL_PWD="$$MYSQL_ROOT_PASSWORD" exec mysqldump -u root --single-transaction --routines --triggers "$$MYSQL_DATABASE"' | gzip > "$$file"); then \
	  $(call ok,Dumped $(ENV) into $$file); \
	else rm -f "$$file"; $(call fail,The dump of $(ENV) failed); fi

db-restore: env-guard docker-env confirm ## ♻️  Restore FILE into the database of ENV (asks first in production)
	[ -f "$(FILE)" ] || $(call fail,Set FILE to a dump from make db-dump)
	gzip -dc "$(FILE)" | $(COMPOSE) exec -T $(DB_SERVICE) sh -c 'MYSQL_PWD="$$MYSQL_ROOT_PASSWORD" exec mysql -u root "$$MYSQL_DATABASE"'
	$(call ok,Restored $(FILE) into $(ENV))

##@ 📦 Maintenance

outdated: ## 📦 List outdated Composer and npm packages
	$(MAKE) --no-print-directory run ENV=development CMD="composer outdated --direct"
	$(MAKE) --no-print-directory run ENV=development CMD="sh -c 'npm outdated || true'"

audit: ## 🛡️  Check the dependencies for known vulnerabilities
	$(MAKE) --no-print-directory run ENV=development CMD="composer audit"
	$(MAKE) --no-print-directory run ENV=development CMD="npm audit --audit-level=high"

.PHONY: help setup env doctor dev-up dev-down dev-logs dev-ps dev-shell dev-clean artisan seed lint typecheck test check smoke network stage-deploy stage-migrate stage-logs stage-ps stage-down prod-deploy prod-migrate prod-logs prod-ps prod-down env-guard env-file docker-env confirm up down deploy migrate logs ps shell exec run config configs docker-clean db-dump db-restore outdated audit
