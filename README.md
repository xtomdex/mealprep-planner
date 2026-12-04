# mealprep-planner

[![CI](https://github.com/xtomdex/mealprep-planner/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/xtomdex/mealprep-planner/actions/workflows/ci.yml)

A Symfony 8.1 / PHP 8.5 REST API that turns a weekly meal plan into a shopping list.

**A demo project, not a production application.** It shows how I build Symfony backends: a small, real domain implemented with a layered architecture, enforced boundaries and an automated test suite.

The domain is adapted from my own meal-prep product: pick dishes for the week → break them down into prep components → aggregate a shopping list with quantities (a bill of materials). Everything else in this repository is the engineering around that core.

Works today: the catalog, meal plans and shopping lists over a REST API on PostgreSQL, 599 tests, and a production image that CI builds on every pull request.

## What it does

- **Products** are what you buy, each in one measurement category: weight, volume, count or portion.
- **Components** are recipes with a yield ("tomato sauce, 4 portions"). They contain products and other components, one level deep: a component used inside another cannot contain components itself.
- **Dishes** are what you eat. A dish describes one portion: products and portions of components.
- A **meal plan** covers seven days and holds entries: a dish, a day, a number of portions. A finalized plan cannot change.
- The **shopping list** is generated from a plan: each dish is broken down into components and then products (a bill of materials), equal products are added up, and every amount is rounded up to a whole number of its canonical unit (334 g, not 333.33 g or 0.334 kg).
- A list is a snapshot. It becomes stale when an entry changes after it was generated, and generating it again refreshes it. Finalizing a plan neither makes a list stale nor refreshes it: a list that was stale before finalizing stays stale, because it was built from an older version of the plan.

| Method | Path | What |
|---|---|---|
| `POST` | `/api/products` | Create a product |
| `GET` | `/api/products` | List products |
| `POST` | `/api/components` | Create a component with its recipe lines |
| `GET` | `/api/components` | List components |
| `POST` | `/api/dishes` | Create a dish with its lines |
| `GET` | `/api/dishes` | List dishes |
| `GET` | `/api/dishes/{id}` | One dish with its lines |
| `POST` | `/api/plans` | Create a seven-day plan |
| `GET` | `/api/plans` | List plans |
| `GET` | `/api/plans/{id}` | One plan with its entries |
| `POST` | `/api/plans/{id}/entries` | Add an entry: 201, or 200 when it merges into the same day and dish |
| `DELETE` | `/api/plans/{id}/entries/{entryId}` | Remove an entry: 204, also when it is already gone |
| `POST` | `/api/plans/{id}/finalize` | Freeze the plan |
| `POST` | `/api/plans/{id}/shopping-list` | Generate the list: 201 the first time, 200 when it replaces the old one |
| `GET` | `/api/plans/{id}/shopping-list` | The list, with a `stale` flag |
| `GET` | `/health` | 200 when the database answers a query, 503 when it does not |

Every error is `application/problem+json` (RFC 9457): `type`, `title`, `status`, `detail`, plus `errors[]` with JSON Pointers for a malformed body (400), `resource`/`id` for a 404 and the invariant `code` for a 409 or 422.

## How it is built

Three modules, each with three layers: `src/<Module>/{Domain,Application,Infrastructure}`. **Catalog** holds products, components and dishes. **Planning** holds plans and shopping lists. **Shared** holds the kernel: ids, quantities, buses, the error format. **Reporting** (SQL reports on the read side) is planned and has no code yet.

The arrows show which layer may import which. [`deptrac.yaml`](deptrac.yaml) defines the rules and CI fails on a violation.

```mermaid
flowchart TB
    subgraph Planning
        PI[Infrastructure] --> PA[Application] --> PD[Domain]
    end
    subgraph Catalog
        CI[Infrastructure] --> CA[Application] --> CD[Domain]
    end
    subgraph Shared
        SI[Infrastructure] --> SA[Application] --> SD[Domain]
    end
    PI -- "reads the catalog" --> CA
    PI --> SI
    CI --> SI
    PA --> SA
    CA --> SA
    PD --> SD
    CD --> SD
```

A layer may also import what the layers it points to may import; the diagram leaves those arrows out. Only Infrastructure may use Symfony and the Doctrine ORM. Outside the project, Domain and Application may import only PSR interfaces, and the domain also Doctrine Collections (a data-structure library, no ORM). Between modules, only Infrastructure may call another module's Application layer; today the one such call is Planning reading the catalog.

Key decisions:

- **Aggregates guard their invariants, each with a code.** A broken rule throws with a code such as `PLN-04` (a finalized plan cannot change), and the code reaches the client: 422 for invalid input, 409 when the current state forbids the change. A body of the wrong shape is a 400 before it reaches the domain. See [`MealPlan`](src/Planning/Domain/Model/MealPlan.php) and [`ProblemDetailsMapper`](src/Shared/Infrastructure/Http/ProblemDetailsMapper.php).
- **Quantities are decimal strings with a unit, never floats.** Arithmetic uses BCMath, the database column is `numeric`, and a JSON number in a request is refused with a 400. See [`Decimal`](src/Shared/Domain/Decimal/Decimal.php) and [`Quantity`](src/Shared/Domain/Measurement/Quantity.php).
- **Commands return nothing.** The controller generates the id, dispatches the command, then reads the result with a query to answer 201 or 200. Handlers are plain PHP classes; Symfony Messenger stays behind the bus ports. See [`CommandBus`](src/Shared/Application/Bus/CommandBus.php) and [`CreateProductController`](src/Catalog/Infrastructure/Http/CreateProductController.php).
- **CQRS-lite.** Commands and queries go through separate buses and use the same database. Queries return read-only views, never entities. See [`src/Planning/Application/View/`](src/Planning/Application/View/).
- **Ports and adapters.** Repositories are domain interfaces with Doctrine implementations in Infrastructure, mapped in XML ([`config/doctrine/`](config/doctrine/)), so domain classes carry no ORM attributes or imports. Planning reads the catalog through its own port, [`CatalogReader`](src/Planning/Domain/Catalog/CatalogReader.php); the adapter, [`CatalogReaderAdapter`](src/Planning/Infrastructure/Catalog/CatalogReaderAdapter.php), asks Catalog's published queries and translates the answers into Planning's model (an anti-corruption layer).
- **Transactions are explicit.** Every command handler runs its work inside the [`TransactionalRunner`](src/Shared/Application/TransactionalRunner.php) port, and the [Doctrine runner](src/Shared/Infrastructure/Persistence/DoctrineTransactionalRunner.php) flushes once and commits. Domain events are dispatched only after the commit, so nothing reacts to a change that was rolled back.
- **Concurrency ends in a 409 with a code, and the client retries.** Unique constraints settle the races a check in PHP cannot, such as a taken name (`PRD-02`) or two lists for one plan (`SHL-01`); see [`UniqueConstraintConflicts`](src/Shared/Infrastructure/Persistence/UniqueConstraintConflicts.php). Plans and shopping lists carry a version for optimistic locking, so a write based on an old read is refused (`PLN-08`, `SHL-04`); see [`MealPlan.orm.xml`](config/doctrine/Planning/MealPlan.orm.xml).

## Run it

Requirements: PHP 8.5 with `bcmath` and `pdo_pgsql`, Composer, Docker.

```bash
composer install
make up        # PostgreSQL 17 in Docker, waits until healthy
make db-init   # dev and test databases + migrations
make check     # code style, static analysis, architecture rules, tests
```

[`requests.http`](requests.http) walks the API's happy path (products → dish → plan → shopping list) in the PhpStorm HTTP client, against `php -S 127.0.0.1:8000 -t public`, and ends with one request per error class.

To run the production image with nginx and PostgreSQL, see [Production image](#production-image).

`make help` lists all targets.

## Tests

599 tests in four suites ([`phpunit.dist.xml`](phpunit.dist.xml)):

| Suite | Tests | What it proves |
|---|---|---|
| [`unit`](tests/Unit) | 391 | Domain rules, and every handler against in-memory fakes of its ports. No database, no kernel. |
| [`contract`](tests/Contract) | 63 | Each repository port and the catalog reader behave the same in the in-memory fake and in the real implementation: both run one shared set of tests, so the fakes the unit tests use can be trusted. |
| [`integration`](tests/Integration) | 70 | Doctrine mapping, constraints and optimistic locking on PostgreSQL; the buses, the transactional runner, the wiring of ports. |
| [`functional`](tests/Functional) | 75 | The HTTP API: each endpoint, each error class, and the whole path from products to a shopping list. |

Tests that depend on time fix the clock. Every test that touches the database runs in a transaction that is rolled back afterwards ([DAMA DoctrineTestBundle](https://github.com/dmaicher/doctrine-test-bundle)), so tests do not see each other's data.

CI ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) runs on every pull request and on `main`:

| Gate | Tool |
|---|---|
| Dependencies | `composer audit` against the advisory database |
| Code style | PHP-CS-Fixer (Symfony rules, strict types, final classes) |
| Static analysis | PHPStan level 8 + strict rules, Doctrine and Symfony extensions |
| Architecture | deptrac, rules in `deptrac.yaml` |
| Schema | migrations build the test database, then `doctrine:schema:validate` |
| Tests | PHPUnit 12, all four suites |
| Image | the production image is built, in a parallel job |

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

## Not here yet

- **Pagination:** planned. Lists return everything.
- **Deletion of products, components and dishes:** planned, refused with a 409 while something uses them.
- **Async catalog import** through a Messenger transport and a worker: planned.
- **Reporting on SQL** (the read side, with indexes and query plans): planned.
- **OpenAPI description:** planned.
- **Deployment to a server, HTTPS, an image registry:** planned.
- **Users and authentication:** deliberately out of scope. This is a single-tenant demo with no owners; an API key on writes may come later.
- **Recipe steps, kitchen inventory, a frontend:** deliberately out of scope. The demo stops at the shopping list.

## How this was built

Built with AI pair-programming (Claude Code). The architecture and every decision are mine; I review every commit and can explain any line of it.

## License

MIT — see [LICENSE](LICENSE).
