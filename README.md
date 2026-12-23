# Laravel Ambassador API

> [!NOTE]
> **Disclaimer:** this is a fork of [antoniopapa/laravel-ambassador](https://github.com/antoniopapa/laravel-ambassador) by Antonio Papa, used for a training course. Credit for the original application goes to its author. This fork updates it and is meant for learning, not for production. See [Changes from the original](#changes-from-the-original).

An ambassador (affiliate) shop: a Laravel API and three frontends.

- **Admins** manage products and see ambassadors, their links and all orders.
- **Ambassadors** create links to a set of products and earn 10% of each completed order.
- **Customers** open a link and pay through Stripe Checkout.

## Stack

| Component | Version | Address from the host |
| --- | --- | --- |
| Traefik (gateway) | 3.7 | http://localhost:8000 |
| PHP / Laravel | 8.6 / 13 | Through the gateway |
| MySQL | `mysql:8` | `localhost:33066` |
| Redis (cache and rankings) | `redis` | `localhost:6379` |
| Kafka (events between services) | 4.4 | `localhost:9094`. Containers use `kafka:9092` |
| Kafka UI (topics and messages) | `kafbat/kafka-ui` | http://localhost:8080 |
| Mailpit (catches outgoing email) | `axllent/mailpit` | http://localhost:8025 |

Authentication uses Laravel Sanctum tokens.

## Project layout

The application is being split from a monolith into microservices.

| Folder | Contents |
| --- | --- |
| `monolith/` | The Laravel application. Shrinks as services are extracted |
| `services/email/` | Email service (Laravel). Runs as `email` and as the queue worker `email_queue`. Not connected to the monolith yet |
| `frontends/` | Admin, ambassador and checkout frontends |
| `gateway/` | Traefik routes |

## Addresses

Traefik listens on port 8000 and routes by host name. Browsers resolve `*.localhost` to your machine, so no hosts file changes are needed.

| Address | Goes to |
| --- | --- |
| http://admin.localhost:8000 | Admin frontend (`frontends/admin`) |
| http://ambassador.localhost:8000 | Ambassador frontend (`frontends/ambassador`) |
| http://checkout.localhost:8000/{code} | Checkout frontend (`frontends/checkout`) |
| http://localhost:8000 | Laravel |
| `/api` on any of the above | Laravel |
| http://traefik.localhost:8000/dashboard/ | Traefik dashboard |

Routes are defined in [`gateway/routes.yaml`](gateway/routes.yaml) and reload when the file changes. Each frontend calls `/api` on its own host, so the login cookie is always sent.

The frontends run as production builds. After changing one, rebuild it, for example with `docker compose up -d --build frontend-admin`. To work on one with live reload, run `npm install` and then `npm start` in its folder (`npm run dev` for checkout). It then calls the API at `http://localhost:8000`.

### Frontend pages

**Admin**, http://admin.localhost:8000

| Page | Shows | API calls (under `/api/admin`) |
| --- | --- | --- |
| `/` | Redirects to `/users` | |
| `/login`, `/register` | Sign in, create an admin | `POST /login`, `POST /register` |
| `/profile` | Edit details and password | `PUT /users/info`, `PUT /users/password` |
| `/users` | Ambassadors | `GET /ambassadors` |
| `/users/{id}/links` | Links of an ambassador | `GET /users/{id}/links` |
| `/products` | Products | `GET /products`, `DELETE /products/{id}` |
| `/products/create`, `/products/{id}/edit` | Product form | `GET`, `PUT /products/{id}`, `POST /products` |
| `/orders` | Orders | `GET /orders` |

**Ambassador**, http://ambassador.localhost:8000

| Page | Shows | API calls (under `/api/ambassador`) |
| --- | --- | --- |
| `/` | Products, filtered in the browser. Create links | `GET /products/frontend`, `POST /links` |
| `/backend` | Products, filtered by the API. Create links | `GET /products/backend`, `POST /links` |
| `/login`, `/register` | Sign in, create an ambassador | `POST /login`, `POST /register` |
| `/profile` | Edit details and password | `PUT /users/info`, `PUT /users/password` |
| `/stats` | Links with their revenue | `GET /stats` |
| `/rankings` | Ambassadors by revenue | `GET /rankings` |

Both also call `GET /user` and `POST /logout` from the layout.

**Checkout**, http://checkout.localhost:8000

| Page | Shows | API calls (under `/api/checkout`) |
| --- | --- | --- |
| `/{code}` | Products of a link and the order form | `GET /links/{code}`, `POST /orders` |
| `/success` | Return page after paying. Confirms the order | `POST /orders/confirm` |
| `/error` | Return page after cancelling | |

### Backend services

Today the monolith (`backend` in Docker Compose) serves every API route. The plan for the split:

| Service | Routes it will own | Status |
| --- | --- | --- |
| `users` | `register`, `login`, `logout`, `user`, `users/info`, `users/password`, under both `/api/admin` and `/api/ambassador` | In the monolith |
| `admin` | The rest of `/api/admin/*` | In the monolith |
| `ambassador` | The rest of `/api/ambassador/*` | In the monolith |
| `checkout` | `/api/checkout/*` | In the monolith |
| `email` | None. Sends email when an order is completed | In the monolith |

All endpoints are listed under [API](#api).

## Changes from the original

- **PHP** 7.4 to 8.6, and **Laravel** 8 to 13, with the configuration and middleware changes this required.
- **Dependencies:** updated Sanctum, Predis, PHPUnit and the development tools. Removed `fideloper/proxy` and `fruitcake/laravel-cors`, which Laravel now covers itself.
- **Stripe:** replaced `cartalyst/stripe` with the official `stripe/stripe-php`, and moved the checkout to the current line item format.
- **MySQL:** data moved from `storage/dbdata`, which was committed to git, to a Docker volume. The original files did not start on Linux (see [Database storage](#database-storage)).
- **Tests:** added feature tests for authentication, products, links, stats and orders.
- **Frontends and gateway:** added the three frontends to this repository, behind Traefik.
- **Documentation:** replaced the default Laravel README with this one.

## Getting started

Requires Docker with Docker Compose.

```bash
cp monolith/.env.example monolith/.env
docker compose build
docker compose run --rm backend composer install
cp services/email/.env.example services/email/.env
docker compose run --rm email composer install
docker compose run --rm email php artisan key:generate
docker compose run --rm backend php artisan key:generate
docker compose up -d
docker compose exec backend php artisan migrate --seed
docker compose exec email php artisan migrate
```

- `composer install` is needed even though the image runs it: the `monolith/` folder is mounted over `/app`, which hides the image's `vendor` directory.
- On the first start MySQL takes a few seconds to initialise. If `migrate` cannot connect, wait and run it again.
- `monolith/.env` is ignored by git. Keep your `APP_KEY` and Stripe secret there, not in `.env.example`.

### Configuration

The defaults in `monolith/.env.example` work with Docker Compose. Set these to use the related features:

| Variable | Purpose |
| --- | --- |
| `STRIPE_SECRET` | Stripe secret key, needed to create orders |
| `CHECKOUT_URL` | Base URL of the checkout frontend, used for Stripe's `/success` and `/error` redirects |
| `MAIL_HOST`, `MAIL_PORT` | SMTP server for the emails sent when an order is completed. Defaults to Mailpit, which shows them at http://localhost:8025 |

### Users

The seeders create 30 ambassadors with random emails and the password `password`. They do not create an admin, so register one:

```bash
curl -X POST http://localhost:8000/api/admin/register \
  -H 'Accept: application/json' \
  -d 'first_name=Admin&last_name=User&email=admin@example.com&password=secret&password_confirm=secret'
```

Admin registration is open to anyone. Restrict it before exposing this API publicly.

## API

All paths start with `/api`. Logging in sets a `jwt` cookie that authenticates later requests. Send `Accept: application/json` to get errors as JSON.

### Admin and ambassador accounts

Available under both `/admin` and `/ambassador`. Tokens only work for the side they were issued for.

| Method | Path | Login required |
| --- | --- | --- |
| POST | `/register` | No |
| POST | `/login` | No |
| GET | `/user` | Yes |
| POST | `/logout` | Yes |
| PUT | `/users/info` | Yes |
| PUT | `/users/password` | Yes |

### Admin

All of these require an admin login.

| Method | Path | Description |
| --- | --- | --- |
| GET | `/admin/ambassadors` | List ambassadors |
| GET | `/admin/users/{id}/links` | Links of a user |
| GET | `/admin/orders` | List orders |
| GET, POST | `/admin/products` | List or create products |
| GET, PUT, DELETE | `/admin/products/{id}` | Show, update or delete a product |

### Ambassador

| Method | Path | Login required | Description |
| --- | --- | --- | --- |
| GET | `/ambassador/products/frontend` | No | All products, for filtering in the client |
| GET | `/ambassador/products/backend` | No | Paginated products. Query: `s` (search), `sort` (`asc` or `desc` by price), `page` |
| POST | `/ambassador/links` | Yes | Create a link. Body: `products` (array of product ids) |
| GET | `/ambassador/stats` | Yes | Completed orders and revenue per link |
| GET | `/ambassador/rankings` | Yes | Ambassadors ranked by revenue |

Both product lists are cached in Redis for 30 minutes and cleared when a product changes through the API.

### Checkout

| Method | Path | Description |
| --- | --- | --- |
| GET | `/checkout/links/{code}` | Link with its ambassador and products |
| POST | `/checkout/orders` | Create an order and a Stripe Checkout session |
| POST | `/checkout/orders/confirm` | Complete an order. Body: `source` (Stripe session id) |

Confirming an order emails the admin and the ambassador.

## Useful commands

```bash
docker compose exec backend php artisan test              # tests, on in-memory SQLite
docker compose exec backend php artisan update:rankings   # recalculate the rankings in Redis
docker compose exec backend php artisan route:list        # list all routes
docker compose logs -f db                                 # MySQL logs
```

Rankings are only updated when `update:rankings` runs.

## Database storage

All services share one MySQL container, but each has its own database: `ambassador` for the monolith and `email` for the email service. A service must never read another service's database.

To add a database for a new service, add it to [`mysql/create-databases.sql`](mysql/create-databases.sql). That file only runs when the volume is empty, so also create it by hand if MySQL already has data:

```bash
docker compose exec db mysql -uroot -proot -e 'CREATE DATABASE IF NOT EXISTS email'
```

MySQL data lives in the `dbdata` Docker volume, not in the project folder. `docker compose down` keeps it; `docker compose down -v` **deletes it**.

Do not share MySQL data directories between operating systems. MySQL fixes `lower_case_table_names` when it creates the data directory, and the default differs between macOS (`2`) and Linux (`0`). A directory copied from macOS to Linux fails to start with:

```
Different lower_case_table_names settings for server ('0') and data dictionary ('2').
```

Use `mysqldump` to move data instead.
