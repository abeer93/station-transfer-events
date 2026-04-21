.PHONY: run test migrate fresh setup

## Start the local development server
run:
	php artisan serve

## Run all tests
test:
	php artisan test

## Run database migrations
migrate:
	php artisan migrate

## Fresh migrate (drop all tables and re-migrate)
fresh:
	php artisan migrate:fresh

## Initial setup (install dependencies + migrate)
setup:
	composer install
	cp -n .env.example .env || true
	php artisan key:generate
	php artisan migrate

## Docker: build and start all containers
docker-up:
	docker compose up --build -d

## Docker: stop all containers
docker-down:
	docker compose down

## Docker: run tests in container
docker-test:
	docker compose run --rm app php artisan test
