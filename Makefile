# Makefile pour Easy API Bundle

.PHONY: help install install-dev test test-coverage test-coverage-html coverage rebuild test-filter clean-code clean start stop shell connect phpunit

# Couleurs
GREEN := \033[0;32m
YELLOW := \033[0;33m
NC := \033[0m

help: ## Afficher cette aide
	@echo "Commandes disponibles:"
	@echo ""
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "  $(GREEN)%-20s$(NC) %s\n", $$1, $$2}'
	@echo ""

install: ## Installer les dépendances Composer
	docker compose exec -T app composer install --no-interaction

install-dev: ## Installer les dépendances Composer (incluant dev)
	docker compose exec -T app composer install

test: ## Exécuter les tests unitaires et fonctionnels
	docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist

test-coverage: ## Exécuter les tests avec couverture de code (texte)
	docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist --coverage-text

test-coverage-html: ## Exécuter les tests avec couverture de code (HTML)
	docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist --coverage-html coverage
	@echo ""
	@echo "Rapport généré dans: coverage/index.html"

coverage: ## Rebuild le conteneur et génère le rapport de couverture HTML
	docker compose build --no-cache
	docker compose up -d
	sleep 3
	docker compose exec -T app composer install
	docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist --coverage-html coverage
	@echo ""
	@echo "Rapport généré dans: coverage/index.html"

rebuild: ## Rebuild le conteneur Docker (avec Xdebug)
	docker compose build --no-cache
	docker compose up -d

test-filter: ## Exécuter les tests avec un filtre
	docker compose exec -T app ./vendor/bin/phpunit --configuration phpunit.xml.dist --filter "$(filter)"

clean-code: ## Appliquer les corrections de style PHP
	docker compose exec -T app ./vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php

clean: ## Nettoyer les fichiers générés
	rm -rf .php-cs-fixer.cache .phpunit.result.cache coverage tests/Functional/var
	docker compose down

start: ## Démarrer le conteneur Docker
	docker compose up -d

stop: ## Arrêter le conteneur Docker
	docker compose down

shell: ## Ouvrir un shell dans le conteneur
	docker compose exec app sh

connect: ## Se connecter au conteneur avec un shell interactif
	docker exec -it easy-api-bundle-app sh

phpunit: ## Exécuter PHPUnit directement
	./vendor/bin/phpunit --configuration phpunit.xml.dist
