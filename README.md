# Laravel Ambassador API

REST API for an ambassador (affiliate) shop, built while following a Laravel microservices course. Based on [antoniopapa/laravel-ambassador](https://github.com/antoniopapa/laravel-ambassador).

- **Admins** manage products and see ambassadors, their links and all orders.
- **Ambassadors** create links to a set of products and earn 10% of each completed order.
- **Customers** open a link and pay through Stripe Checkout.

## Stack

| Component | Version | Address from the host |
| --- | --- | --- |
| PHP / Laravel | 8.6 / 13 | http://localhost:8000 |
| MySQL | `mysql:8` | `localhost:33066` |
| Redis (cache and rankings) | `redis` | `localhost:6379` |

Authentication uses Laravel Sanctum tokens.

## Getting started

Requires Docker with Docker Compose.

```bash
docker compose build
docker compose run --rm backend composer install
docker compose run --rm backend php artisan key:generate
docker compose up -d
docker compose exec backend php artisan migrate --seed
```

- `composer install` is needed even though the image runs it: the project folder is mounted over `/app`, which hides the image's `vendor` directory.
- On the first start MySQL takes a few seconds to initialise. If `migrate` cannot connect, wait and run it again.
- `.env` is tracked by git. Do not commit your `APP_KEY` or Stripe secret.

### Configuration

The defaults in `.env` work with Docker Compose. Set these to use the related features:

| Variable | Purpose |
| --- | --- |
| `STRIPE_SECRET` | Stripe secret key, needed to create orders |
| `CHECKOUT_URL` | Base URL of the checkout frontend, used for Stripe's `/success` and `/error` redirects |
| `MAIL_HOST`, `MAIL_PORT` | SMTP server for the emails sent when an order is completed |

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

MySQL data lives in the `dbdata` Docker volume, not in the project folder. `docker compose down` keeps it; `docker compose down -v` **deletes it**.

Do not share MySQL data directories between operating systems. MySQL fixes `lower_case_table_names` when it creates the data directory, and the default differs between macOS (`2`) and Linux (`0`). A directory copied from macOS to Linux fails to start with:

```
Different lower_case_table_names settings for server ('0') and data dictionary ('2').
```

Use `mysqldump` to move data instead.
