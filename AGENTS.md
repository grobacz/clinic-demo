# AGENTS.md — Clinic Demo

> **CRITICAL REMINDER FOR ALL AGENTS (INCLUDING YOU)**: This file MUST be updated whenever:
> - A new technology, tool, or dependency is added or removed
> - A new project convention, coding style, or architectural pattern is decided
> - A new directory, module, or significant file structure is created
> - Build steps, test commands, or development workflows change
> - Any decision in ARCHITECTURE_PLAN.md or PROJECT_PROPOSITION.md is revised
>
> **When you make a change, update this file BEFORE finishing your task.**

---

## Project Overview

A full-stack reference implementation of a clinic scheduling system demonstrating hard backend problems: optimistic locking, idempotency, conflict detection, event-sourced audit logs, and real-time cross-client synchronization. Paired with thin React (web) and React Native (mobile) demonstration frontends.

**Repository root**: `.`

**Documentation**: All detailed documentation lives in `docs/`. Root markdown files (`PROJECT_PROPOSITION.md`, `ARCHITECTURE_PLAN.md`, `IMPLEMENTATION_PROGRESS.md`) are reduced summaries that reference the docs directory.

---

## Tech Stack

| Layer | Technology |
|-------|------------|
| Backend | Symfony 7 (PHP 8.3) |
| Database | PostgreSQL 16 |
| Cache / PubSub | Redis |
| API | GraphQL (API Platform) with REST fallback |
| Real-time | Server-Sent Events (SSE) over Redis pub/sub |
| Web frontend | React 19 + Vite 8 |
| Mobile frontend | React Native 0.81 (Expo 54) |
| Testing | PHPUnit 12.5, phpstan-phpunit |
| Static analysis | PHPStan (max level on `src`, with Doctrine support) |
| Code style | PHP-CS-Fixer |
| Dev environment | Docker Compose |

---

## Development Workflow — The Testing Loop

**Every agent MUST follow this loop when writing or modifying code.** Do NOT produce large batches of untested code and hand it off. Verify incrementally.

### Step 1: Before Writing Code
- Read the relevant section of `docs/architecture.md` to understand the actual implementation.
- Check `docs/drift-report.md` for known deviations from the original plan.
- Check if the change affects the data model, API schema, or event flow — if so, discuss or document it first.

### Step 2: While Writing Code
- Write small, testable units (functions, methods, classes).
- Follow the existing directory structure and naming conventions.
- Add or update unit tests for any new domain logic, value objects, or services.

### Step 3: Before Declaring Code "Done"
Run these commands in order. **If any step fails, fix the issue before proceeding.**

```bash
# 1. Static analysis
cd backend
vendor/bin/phpstan analyse src --level=max

# 2. Code style check (or fix)
vendor/bin/php-cs-fixer fix --dry-run --diff src/
# If violations exist:
vendor/bin/php-cs-fixer fix src/

# 3. Unit tests
php bin/phpunit tests/Unit

# 4. Integration tests (if infrastructure changed)
php bin/phpunit tests/Integration

# 5. Concurrency tests (if booking logic changed; requires Docker services)
php bin/phpunit tests/Concurrency
```

### Step 4: After Code Works
- Update `AGENTS.md` if you introduced a new pattern, tool, or directory.
- Update `ARCHITECTURE_PLAN.md` if the architecture or data flow changed.
- Update `PROJECT_PROPOSITION.md` only if the scope or goals changed.

---

## Project Structure

```
./
├── README.md                     # Project overview, quick start, API docs
├── PROJECT_PROPOSITION.md        # Goals, features, scope guardrails (reduced — see docs/)
├── ARCHITECTURE_PLAN.md          # System design, data flow, API schema, DB design (reduced — see docs/)
├── AGENTS.md                     # This file — conventions, workflow, reminders
├── IMPLEMENTATION_PROGRESS.md    # Phase tracker (reduced — see docs/)
├── docs/                         # Technical documentation
│   ├── project-overview.md       # Actual project state, structure, quick start
│   ├── architecture.md           # Real implementation architecture, API surface, data model
│   ├── implementation-status.md  # Test matrix, verification commands, known limitations
│   ├── drift-report.md           # Categorized gap analysis: plan vs. reality
│   └── api-platform-graphql-input-dto-limitation.md
├── docker-compose.yml            # Dev environment: PHP, Nginx, Postgres, Redis, frontends
├── backend/                      # Symfony application
│   ├── src/
│   │   ├── ApiResource/          # API Platform resource marker classes (GraphQL)
│   │   ├── Domain/               # Entities, Value Objects, Domain Events, Repository interfaces
│   │   ├── Application/          # Commands, Queries, Handlers, DTOs
│   │   │   └── Transaction/      # Application transaction port used by handlers
│   │   └── Infrastructure/       # Doctrine repos, API Platform processors/providers, Redis, controllers
│   │       ├── ApiPlatform/      # Processors, Providers, Input DTOs, Output Resources
│   │       ├── Controller/       # REST controllers (ReadApiController, SseController, SimulationController, BookAppointmentController, CancelAppointmentController)
│   │       ├── Http/             # CORS listener
│   │       ├── Persistence/      # Doctrine entities, repositories, DefaultAvailabilityEngine, DoctrineConflictDetector
│   │       └── Redis/            # RedisEventPublisher, RedisIdempotencyStore
│   ├── tests/
│   │   ├── Unit/                 # Domain & Application unit tests
│   │   ├── Integration/          # DB, Redis, handler integration tests
│   │   ├── Api/                  # GraphQL/HTTP endpoint tests
│   │   └── Concurrency/          # Parallel race-condition tests
│   ├── config/
│   ├── docker/                   # PHP-FPM, Nginx container definitions
│   └── composer.json
├── frontend-web/                 # React 19 + Vite
│   ├── src/
│   │   ├── components/           # PhysicianList, PhysicianCalendar, SimulationPanel
│   │   ├── hooks/                # useRealtimeUpdates (SSE with exponential backoff)
│   │   └── apollo-client.ts      # HttpLink to http://localhost:8082/api/graphql
│   └── vite.config.ts
└── frontend-mobile/              # React Native (Expo)
    ├── src/
    │   ├── components/           # PhysicianList, PhysicianCalendar, SimulationPanel
    │   ├── hooks/                # useRealtimeUpdates (SSE via react-native-sse)
    │   └── apollo-client.ts      # Platform-aware URI (10.0.2.2 for Android)
    └── app.json
```

> **Note**: `src/Entity/`, `src/Repository/`, and `src/Controller/` at the backend root are legacy placeholder directories containing only `.gitignore` files. All actual code lives under `src/Infrastructure/` and `src/ApiResource/`.

---

## Coding Conventions

### PHP (Backend)
- **PHP 8.3 features**: Use constructor property promotion, readonly properties, and named arguments where appropriate.
- **Strict typing**: Every PHP file must begin with `declare(strict_types=1);`.
- **Naming**: PSR-12 compliant. Classes `PascalCase`, methods/variables `camelCase`, constants `SCREAMING_SNAKE_CASE`.
- **Domain purity**: Domain entities and value objects MUST NOT depend on Symfony, Doctrine, or any framework class. They are plain PHP objects.
- **Immutability**: Value objects are immutable. Entities mutate only through explicit domain methods that enforce invariants.
- **Exceptions**: Use specific domain exceptions (`OptimisticLockException`, `SlotNotAvailableException`) rather than generic `\Exception` or `\RuntimeException`.
- **Type hints**: Use native types everywhere. Return types and parameter types are mandatory.

### TypeScript (Frontends)
- **Strict mode**: Both React and React Native projects use `strict: true` in `tsconfig.json`.
- **Naming**: Components `PascalCase`, hooks `useCamelCase`, utility functions `camelCase`.
- **GraphQL**: Use generated types from the GraphQL schema. Do not hand-write interfaces that duplicate the schema.
- **State**: Apollo Client cache is the primary state manager. Use local React state only for ephemeral UI state (modals, forms).

---

## Testing Rules

1. **Every domain class must have unit tests.** Coverage target: 100% of domain and application layers.
2. **Every GraphQL mutation and query must have an API test.**
3. **Concurrency tests are mandatory** for any change to booking logic. They live in `tests/Concurrency/`.
4. **Event log assertions are mandatory** for any mutation. After a booking or cancellation, assert the event stream contains the expected event.
5. **Integration tests use real containers.** Do NOT mock the database or Redis in integration tests. Use Symfony's `KernelTestCase` with a real PostgreSQL and Redis instance.
6. **Tests must run in CI.** If a test is flaky, fix it — do not skip it.

---

## Commit & Change Discipline

- **One concern per change**: A commit/PR should address a single feature, fix, or refactoring. Do not mix formatting changes with logic changes.
- **No broken code in main**: Do not write code that you know is incomplete or fails tests with the intention of "fixing it later." Use the testing loop above.
- **Documentation updates are part of the change**: If your code change alters how something works, the docs (including this file) must be updated in the same logical unit of work.

---

## Common Commands

```bash
# Start the full dev environment
docker compose up -d

# Backend shell
docker compose exec php bash

# Run backend tests
cd backend && php bin/phpunit

# Run static analysis
cd backend && vendor/bin/phpstan analyse src --level=max

# Fix code style
cd backend && vendor/bin/php-cs-fixer fix src/

# Run Doctrine migrations
cd backend && php bin/console doctrine:migrations:migrate

# Web frontend dev server
cd frontend-web && npm run dev

# Mobile frontend (Expo)
cd frontend-mobile && npx expo start
```

---

## Decisions Log

| Date | Decision | Reason |
|------|----------|--------|
| 2024-XX-XX | Redis chosen over Kafka/RabbitMQ | Sufficient for pub/sub + caching; keeps dev footprint minimal. See ARCHITECTURE_PLAN.md §14 |
| 2024-XX-XX | SSE chosen over WebSockets | One-way push is sufficient; SSE auto-reconnects natively |
| 2024-XX-XX | Event sourcing for audit only | Operational state stays in relational tables for simplicity; event log is append-only audit trail |
| 2024-XX-XX | GraphQL primary, REST fallback | Precise data fetching for calendar views; REST available for SSE simplicity if needed |
| 2024-XX-XX | PHPStan max level on `src` only | Tests validated by PHPUnit; PHPStan focuses on production code correctness |
| 2024-XX-XX | phpstan-phpunit added | Enables PHPStan awareness of PHPUnit mocks in test files |
| 2024-XX-XX | phpstan-doctrine added | Enables PHPStan awareness of Doctrine ORM entity mappings and repository return types |
| 2026-04-30 | Application-level `TransactionRunner` port added | Booking must commit appointment creation, slot version update, audit append, and conflict writes atomically while keeping Doctrine out of domain code |
| 2026-04-30 | Concurrency tests use HTTP via `curl_multi` against Docker Nginx/PHP-FPM | Verifies the real request path and parallel booking behavior without adding a new test dependency |
| 2026-04-30 | Minimal API CORS listener added for local frontends | Allows browser demos on `localhost:3000` / `localhost:5173` to call the Symfony API on `localhost:8082` without adding a CORS bundle |
| 2026-04-30 | Application read handlers exposed through authenticated REST fallback endpoints | Keeps `availableSlots`, appointment details, conflicts, and audit event reads usable while clean custom GraphQL operation names remain planned |
| 2026-05-01 | API Platform mapping paths extended to include `src/Infrastructure/ApiPlatform/Resource` | Allows `BookAppointmentOutput` and other output DTOs to be recognized as API Platform resources for structured GraphQL responses |
| 2026-05-01 | `BookAppointmentProcessor` includes current slot version in optimistic-lock error messages | Frontends can display the current version so users know what to retry with |
| 2026-05-01 | Frontends use custom `bookAppointment` mutation | Custom mutation names configured via API Platform processors; auto-generated names replaced |
| 2026-05-01 | `ConflictDetected` events appended to EventStore in addition to Redis publish | Event-sourced audit log must capture conflict detection for full traceability; integration tests assert `conflict_detected` rows exist |
| 2026-05-01 | SSE heartbeat and timeout added to `SseController` | Prevents dead connections from consuming PHP-FPM workers indefinitely; Nginx config updated with SSE-specific location block |
| 2026-05-02 | `SimulationController` added with educational endpoints | Provides REST endpoints for demonstrating double-booking, conflict injection, DST transitions, idempotency replay, and cross-client race scenarios |
| 2026-05-02 | `SimulationPanel` components added to both web and mobile frontends | Floating action button (mobile) / bottom-right panel (web) with controls for all simulation scenarios |
| 2026-05-02 | GitHub Actions CI workflow added | Runs PHPStan, PHP-CS-Fixer, unit/API/integration tests, and frontend type checks/builds on push/PR |
| 2026-05-02 | Test database isolation for CI | Uses dedicated `clinic_test` database with separate PostgreSQL/Redis containers per test job |
| 2026-05-02 | `GraphQlInputDenormalizer` added to bypass API Platform IRI resolution | API Platform's `ItemNormalizer` treats input DTO `id` fields as IRI references, causing denormalization failures. Custom normalizer at priority 64 delegates to `ObjectNormalizer` instead. See `docs/api-platform-graphql-input-dto-limitation.md` |

---

## Known Issues & Workarounds

- **API Platform GraphQL input DTO denormalization**: `ItemNormalizer` treats the `id` field in input DTOs as an IRI reference, causing "No resource associated to /api/.well-known/genid/..." errors. **Workaround**: `GraphQlInputDenormalizer` registered at priority 64 intercepts input DTO denormalization and delegates to `ObjectNormalizer`. See `docs/api-platform-graphql-input-dto-limitation.md` for full details.
- **API route priority conflicts**: API Platform auto-generates REST routes for Doctrine entities (e.g., `/api/conflicts`, `/api/appointment_events`) that can intercept requests intended for custom REST controllers. The custom controllers (`ReadApiController`) work correctly when accessed directly, but API Platform's generated routes may take precedence during tests. **Workaround**: Use the GraphQL endpoints for queries, or ensure custom routes are registered before API Platform's auto-generated ones.
- **SSE uses blocking `Redis::subscribe()`**: The `SseController` calls `Redis::subscribe()` which blocks the PHP-FPM worker for the lifetime of the connection. This is acceptable for a reference implementation with a few demo users but would need async handling (e.g., Swoole, ReactPHP, or a dedicated SSE server) for production.
- **Docker networking**: The `postgres` container may not be reachable from the `php` container by hostname if the Docker network was created before the containers were properly linked. **Workaround**: Run `docker compose down && docker compose up -d` to recreate the network, or manually connect: `docker network connect clinic-demo_clinic_network clinic_postgres`.
- **PHPStan mixed-type warnings on API Platform providers**: The `$context['graphql_args']` array returns `mixed` types, causing PHPStan errors at max level. These are pre-existing and do not affect runtime correctness.

---

## Reminder Checklist (For Every Task)

Before finishing any task, verify:

- [ ] Code follows conventions in this file
- [ ] Unit tests written and passing
- [ ] Integration tests passing (if infrastructure touched)
- [ ] PHPStan passes at configured level
- [ ] PHP-CS-Fixer passes
- [ ] `AGENTS.md` updated if conventions/tools/structure changed
- [ ] `docs/architecture.md` updated if architecture/data flow changed
- [ ] `docs/drift-report.md` updated if new deviations discovered
- [ ] `PROJECT_PROPOSITION.md` updated only if scope/goals changed

---

*Last updated: 2026-05-02 — This file is a living document. Update it as the project evolves.*
