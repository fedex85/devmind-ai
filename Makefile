.DEFAULT_GOAL := help
PHP := docker compose exec php

.PHONY: help up down build install shell test test-unit stan cs cs-fix qa coverage

help: ## Muestra esta ayuda
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}'

build: ## Construye las imágenes
	docker compose build

up: ## Levanta el entorno (php, nginx, postgres, mongo, redis, rabbitmq y worker)
	docker compose up -d --wait

down: ## Detiene el entorno
	docker compose down

install: ## Instala dependencias de Composer
	$(PHP) composer install

shell: ## Abre una shell en el contenedor PHP
	docker compose exec php sh

test: ## Ejecuta toda la batería de PHPUnit
	$(PHP) composer test

test-unit: ## Ejecuta solo las pruebas unitarias
	$(PHP) composer test:unit

stan: ## Análisis estático con PHPStan (nivel 8)
	$(PHP) composer stan

cs: ## Comprueba el estilo con PHP CS Fixer (sin modificar)
	$(PHP) composer cs

cs-fix: ## Corrige el estilo automáticamente
	$(PHP) composer cs:fix

qa: ## Todo lo que exige el CI: estilo + estática + pruebas
	$(PHP) composer qa

coverage: ## Cobertura de pruebas (HTML en ./coverage)
	$(PHP) vendor/bin/phpunit --coverage-html coverage
