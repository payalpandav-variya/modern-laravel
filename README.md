## About Accept Pay Global Modern (APGM)

APGM is a modernisation of the original Accept Pay Global (APGL) payment system.
APGM is built using the Laravel framework and provides a robust and secure platform
for processing payments.

It's core goal is to offer both ACH and EFT payments but is designed to be scalable
and flexible, allowing for easy integration with various payment gateways and services.

## Getting Started

APGM is currently built against PHP 8.4.x and Laravel 12.x so ensure you have
those installed on your local machine.

If you don't please refer to the [Laravel documentation](https://laravel.com/docs/12.x/installation)
before proceeding.

Once PHP and Laravel are installed you can proceed with the following steps:

### 1. Clone the [APGM repository](https://github.com/PayFrame/apgm-laravel-12)

```bash
git clone git@github.com:payframe/apgm-laravel-12 && cd apgm-laravel-12
```

### 2. Install the project dependencies

```bash
composer install
```

### 3. Confirm the tests are passing

```bash
php artisan test --testsuite=Feature --parallel
```

### 3. Run the dev server

```bash
composer dev

```

### 4. In a new terminal window, confirm the API is running

```bash
curl http://localhost:8000/api/v1/health
```

## Development

APGM follows a strict test driven workflow, i.e. all app code must be covered
by tests, preferably written beforehand to avoid false positives.

That being said in the interest of speed and efficiency, we do allow for some leeway,
i.e. if the feature is non-core or relatively simple then Feature tests are sufficient.
However, any functionality that is core or complex must also have Unit tests.

### Feature Tests

Feature tests are written using the modern Pest PHP testing framework and are located
in the tests/Feature directory.

When creating a new feature it's wise to start by looking at an existing feature
file and following the same structure and conventions.

### Unit Tests

Unit tests are also written using the Pest PHP testing framework and are colocated
with the file or unit they are testing; this locality helps to keep things organized
and speeds up code reviews.

### Local Developement Server

The local development server can be started using the following command:

```bash
compose dev
```

To try out anything other than the health check endpoint you will need to [seed a
GlobalSuperAdmin](https://laravel.com/docs/12.x/seeding).

```bash
php artisan db:seed --class=TestsSeeder
```

After running this command you should see some console output similar to:

```bash
*** LOCAL DEV SUPER GLOBAL ADMIN API KEY *** 1|ZtGEUmrgI9bdy7bRFeJgTxnuFH2BoRPxVUtiPHvB31d91dc5
```

Then to hit a more interesting endpoint such as listing all the merchants you can
run the following curl command:

```bash
curl \
    -H "Authorization: Bearer 1|ZtGEUmrgI9bdy7bRFeJgTxnuFH2BoRPxVUtiPHvB31d91dc5" \
    http://localhost:8000/api/v1/merchants
```

## Deployment

The App is intended to be deployed to AWS Fargate as 2 containers in one task,
the database is outside of the containers (managed RDS).

The environment variables that need setting are:

-   APP_KEY - The SECRET application encryption key. This MUST be the same across
    all containers as it's used to encrypt and decrypt data in the database.
-   APP_ENV - Defaults to production.
-   APP_DEBUG - Defaults to false. WARNING when enabled verbose errors are sent
    back to any client, i.e. DO NOT TURN THIS ON IN PRODUCTION.
-   DB_CONNECTION - pgsql
-   DB_HOST - The database host address.
-   DB_PORT - The port the database is listening on.
-   DB_DATABASE - The name of the database.
-   DB_USERNAME - The username of the DB user.
-   DB_PASSWORD - The password of the DB user.

APP Key should be generated once and then set in the AWS environment, never to
be touched again. It should also be kept somewhere else safe - think of it as
the keys to the kingdom.

On first deploy of the app the migrations should be run - TODO: Discuss with
Alok.

To run the application locally in a pseudo production deployment I did the following:

```bash

# 1. Create Database and User
> psql
apgm=# CREATE DATABASE apgm;
apgm=# \c apgm;
apgm=# CREATE USER dan WITH PASSWORD "password";
apgm=# GRANT ALL PRIVILEGES ON DATABASE "apgm" to dan;

# 2. Enable migrations
apgm=# GRANT ALL ON SCHEMA public to dan;
apgm=# \q

# 3. Run App
> export APP_KEY=base64:9C3uUlSX4m3MYPkZFSdQpUUj7MEJKs5ZIkmf1hDP7Y4=
> export DB_HOST=host.docker.internal
> export DB_PORT=5432
> export DB_DATABASE=apgm
> export DB_USERNAME=dan
> export DB_PASSWORD=password

> docker compose up web
```
