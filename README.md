# Laravel Performance Optimisation Challenge

This is a practical optimisation exercise.

Your task is to improve performance in a Laravel application while preserving behaviour.

## Objective

Optimise the challenge endpoint so the performance gate tests pass:

- `GET /challenge/dashboard`

Current code intentionally contains poor data access patterns.

## What You Should Improve

- Eliminate N+1 query patterns.
- Reduce repeated aggregate queries.
- Avoid lazy loading in hot paths.
- Keep response shape and output semantics unchanged.

## Guard Rails

- Do not modify or disable tests.
- Do not change test thresholds.
- Do not remove challenge functionality.
- Keep optimisations readable and maintainable.

## Where To Look

Primary endpoint implementation:

- `app/Http/Controllers/PerformanceDashboardController.php`

Performance test gate:

- `tests/Performance/OptimisationGateTest.php`

## Run With Docker

### Prerequisites

- Docker
- Docker Compose
- Make (recommended)

### First-Time Start

```bash
make build
make bootstrap
make up
```

### Run The Performance Gate

```bash
make test
```

Expected baseline behavior before optimisation:

- Performance gate fails.

Expected behavior after successful optimisation:

- Performance gate passes.

## Reset The Test Environment

Use this before each new attempt or candidate run:

```bash
make reset
```

What reset does:

- Removes containers and volumes.
- Recreates MySQL data from scratch.
- Rebuilds app state from `.env.example`.
- Runs fresh migrations and seeders.
- Starts the app container.

## Useful Commands

```bash
make shell      # open shell in app container
make down       # stop containers
make up         # start containers
make test       # run performance gate tests
make reset      # full clean reset
```

## CI Gate

Pull requests are validated by the optimisation gate workflow:

- `.github/workflows/performance-gate.yml`

A branch should only pass CI when the code is genuinely optimised.
