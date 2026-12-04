# mealprep-planner

**A demo project, not a production application.** It shows how I build Symfony backends: a small, real domain implemented with a layered architecture, enforced boundaries and an automated test suite.

The domain is adapted from my own meal-prep product: pick dishes for the week → break them down into prep components → aggregate a shopping list with quantities (a bill of materials). Everything else in this repository is the engineering around that core.

## Status

Step 0 of the plan: project skeleton and quality gates. The domain, application layer, REST API and deployment arrive in the next steps.

| Gate | Tool |
|---|---|
| Tests | PHPUnit 12 (unit / integration / functional) |
| Static analysis | PHPStan level 8 + strict rules, Doctrine and Symfony extensions |
| Code style | PHP-CS-Fixer (Symfony rules, strict types, final classes) |
| Architecture | deptrac — layer and module rules in `deptrac.yaml` |
| CI | GitHub Actions on every pull request and on `main`, including a build of the production image |

## Run it

Requirements: PHP 8.5 with `bcmath` and `pdo_pgsql`, Composer, Docker.

```bash
composer install
make up        # PostgreSQL 17 in Docker, waits until healthy
make db-init   # dev and test databases + migrations
make check     # code style, static analysis, architecture rules, tests
```

`requests.http` walks the API's happy path (products → dish → plan → shopping list) in the PhpStorm HTTP client, against `php -S 127.0.0.1:8000 -t public`.

Every error is `application/problem+json` (RFC 9457): `type`, `title`, `status`, `detail`, plus `errors[]` with JSON Pointers for a malformed body (400), `resource`/`id` for a 404 and the invariant `code` for a 409 or 422; `requests.http` ends with one request per error. `GET /health` answers 200 when the database answers a query, 503 when it does not.

`make help` lists all targets.

## Production image

`make prod-build` builds one image with PHP-FPM, the app and its production dependencies. Size: 129 MB on arm64, 140 MB on amd64; the PHP base image alone is 97 MB on arm64.

### Stages

| Stage | Base | What it does |
|---|---|---|
| `vendor` | `composer:2` | Installs the dependencies, without an autoloader. Only `composer.json`, `composer.lock` and `vendor/` are copied out, so Composer and git never reach production. |
| `app` | `vendor` | Adds the code and writes the optimized autoloader. Only the code and the files Composer wrote are copied out. |
| `runtime` | `php:8.5-fpm-alpine3.23` | Adds the extensions `bcmath` and `pdo_pgsql`, the PHP and FPM settings, the app and a warm cache. This is the final image. |

### Layers

Docker reuses a layer until something in it, or in a layer before it, changes. So what changes rarely comes first.

| Layer (in order) | Size (arm64) | Rebuilt when |
|---|---|---|
| PHP base image | 97 MB | the base image changes |
| Extensions, `libpq`, health probe | 10.6 MB | the list of packages changes |
| PHP and FPM settings | 1.4 kB | `docker/php/` changes |
| Dependencies: `vendor/`, `composer.json`, `composer.lock` | 19 MB | `composer.json` or `composer.lock` changes |
| Platform check, empty `var/` | 13 B | the dependencies change |
| Code and its autoloader | 1.5 MB | the code changes |
| Warm prod cache | 0.8 MB | the code changes |

A change to the code rebuilds only the last two layers, 2.3 MB together; the dependency layer is reused and does not need to be sent again. The autoloader belongs to the code layer because its class map lists every class in `src/`.

The build stages follow the same rule: `vendor` installs from `composer.json` and `composer.lock` only, and `app` copies the code and writes the autoloader on top of it, so a code change does not download the dependencies again. On a laptop a build takes 30 s without a cache and 3 s after changing one source file.

### Safety

- **Not root.** PHP runs as `www-data` (uid 82). It owns only `var/`, so the app cannot change its own code.
- **No settings inside.** The image has no `.env` file. The app reads only real environment variables, and a missing `DATABASE_URL` is an error.
- **No accidental files.** `.dockerignore` lists what may enter the image; everything else stays out, tests included.
- **Two health checks.** The image asks PHP-FPM whether it answers. The compose file calls `/health` through nginx, which also checks the database.

### Run it

First time: copy the example and put a random value in the two empty settings.

```bash
cp .env.prod.example .env.prod.local
openssl rand -hex 32   # run twice: APP_SECRET and POSTGRES_PASSWORD
```

Then:

```bash
make prod-up      # build, then PostgreSQL -> migrations -> app -> nginx
make prod-smoke   # GET /health and GET /api/products on port 8080
make prod-down    # stop; the data is kept (ARGS=--volumes deletes it)
```

Without `make`: `docker compose --env-file .env.prod.local -f compose.prod.yaml up`, after building the image.

Migrations run in a separate one-off container. The app starts only if they succeed.

### Not here yet

HTTPS, pushing the image to a registry and deploying to a server come with the deployment step.

## How this was built

Built with AI pair-programming (Claude Code). The architecture and every decision are mine; I review every commit and can explain any line of it.

## License

MIT — see [LICENSE](LICENSE).
