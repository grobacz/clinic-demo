# Clinic Demo

A full-stack reference implementation of a clinic scheduling system demonstrating hard backend problems: **optimistic locking**, **idempotency**, **conflict detection**, **event-sourced audit logs**, and **real-time cross-client synchronization**.

Paired with thin React (web) and React Native (mobile) demonstration frontends.

## Architecture

```
┌─────────────────┐       ┌─────────────────┐
│  React Web App  │       │  React Native   │
│    (Vite)       │       │     (Expo)      │
└────────┬────────┘       └────────┬────────┘
         │                         │
         │ GraphQL / SSE           │ GraphQL / SSE
         │                         │
┌────────┴─────────────────────────┴────────┐
│           Symfony 7 API Gateway           │
│  ┌──────────┐  ┌──────────┐  ┌─────────┐ │
│  │ GraphQL  │  │  Event   │  │  SSE    │ │
│  │  Server  │  │ Publisher│  │ Endpoint│ │
│  └──────────┘  └────┬─────┘  └────┬────┘ │
│                     │             │       │
│  ┌──────────────────┴─────────────┘       │
│  │      Application / Domain Layer        │
│  └───────────────────────────────────────┘
│                     │
│  ┌──────────────────┴──────────────────┐
│  │         Infrastructure Layer         │
│  │  Doctrine ORM  │  Redis  │  EventStore│
│  └──────────────────────────────────────┘
└───────────────────────────────────────────┘
         │
    ┌────┴────┐
    │         │
┌───┴───┐ ┌───┴──┐
│PostgreSQL│ Redis  │
│   16    │ Pub/Sub│
└─────────┘ └──────┘
```

## Tech Stack

| Layer | Technology |
|-------|------------|
| Backend | Symfony 7 (PHP 8.3) |
| Database | PostgreSQL 16 |
| Cache / PubSub | Redis |
| API | GraphQL (API Platform) with REST fallback |
| Real-time | Server-Sent Events (SSE) over Redis pub/sub |
| Web frontend | React 19 + Vite |
| Mobile frontend | React Native (Expo) |

## Quick Start

```bash
# 1. Clone and start services
docker compose up -d

# 2. Run migrations (if needed)
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction

# 3. Seed demo data
docker compose exec php php bin/console app:seed-data

# 4. Access the API
# GraphQL: http://localhost:8082/api/graphql
# GraphiQL: http://localhost:8082/api/graphiql
# SSE: http://localhost:8082/events/{physicianId}

# 5. Start web frontend
cd frontend-web && npm install && npm run dev

# 6. Start mobile frontend
cd frontend-mobile && npm install && npx expo start
```

## Key Features

### Optimistic Locking
Every `appointment_slot` carries a `version` integer. Booking mutations validate the version in a `WHERE` clause; a mismatch causes a transaction rollback and a `409` response with the current version.

### Idempotency
Idempotency keys are stored in Redis with a 24-hour TTL. Results are cached **after** the database transaction commits to avoid false positives.

### Transactional Booking
The `BookAppointmentHandler` wraps appointment creation, slot version update, audit event append, and conflict detection in a single database transaction via an application-level `TransactionRunner` port. Events are published to Redis/SSE only after successful commit.

### Event-Sourced Audit Log
The `appointment_event` table is append-only. Every booking and cancellation appends an event. The full history of any appointment can be reconstructed through the `appointmentEvents` query.

### Real-Time Sync
Both frontends open a persistent SSE connection to `/events/{physicianId}`. The backend publishes events to Redis pub/sub, which the SSE controller forwards to connected clients.

## API Endpoints

### GraphQL (Primary)
| Operation | Description |
|-----------|-------------|
| `doctrinePhysicians` | List all physicians |
| `doctrineAppointmentSlots` | List all appointment slots |
| `availableSlots(physicianId, from, to)` | Get free slots for a physician in a date range |
| `appointment(id)` | Get appointment details |
| `appointmentEvents(appointmentId)` | Get audit event stream for an appointment |
| `conflicts(physicianId, status)` | List conflicts for a physician |
| `bookAppointment(input)` | Book an appointment |
| `cancelAppointment(input)` | Cancel an appointment |
| `resolveConflict(input)` | Resolve a conflict |

### REST Fallback
| Method | Path | Description |
|--------|------|-------------|
| GET | `/api/physicians/{id}/available-slots?from=&to=` | Free slots for a physician |
| GET | `/api/appointments/{id}` | Appointment details |
| GET | `/api/appointments/{id}/events` | Audit event stream |
| GET | `/api/conflicts?physicianId=&status=` | List conflicts |
| POST | `/api/appointments/book` | Book appointment |
| POST | `/api/appointments/{id}/cancel` | Cancel appointment |
| GET | `/events/{physicianId}` | SSE event stream |

## Testing

```bash
# Unit tests
docker compose exec php php bin/phpunit tests/Unit

# Integration tests (requires Docker services)
docker compose exec php php bin/phpunit tests/Integration

# API tests (requires Docker services)
docker compose exec php php bin/phpunit tests/Api

# Concurrency tests (requires Docker services)
docker compose exec php php bin/phpunit tests/Concurrency

# Static analysis
docker compose exec php vendor/bin/phpstan analyse src --level=max

# Code style
docker compose exec php vendor/bin/php-cs-fixer fix --dry-run --diff src/
```

## Project Structure

```
clinic-demo/
├── PROJECT_PROPOSITION.md       # Goals, features, scope guardrails
├── ARCHITECTURE_PLAN.md         # System design, data flow, API schema, DB design
├── AGENTS.md                    # Conventions, workflow, reminders for AI agents
├── IMPLEMENTATION_PROGRESS.md   # Phase tracker for unfinished implementation work
├── docs/                        # Technical documentation for known limitations
│   └── api-platform-graphql-input-dto-limitation.md
├── docker-compose.yml           # Dev environment: PHP, Nginx, Postgres, Redis, frontends
├── backend/                     # Symfony application
│   ├── src/
│   │   ├── ApiResource/         # API Platform resource marker classes
│   │   ├── Domain/              # Pure domain layer (entities, VOs, events, repo interfaces)
│   │   ├── Application/         # CQRS layer (commands, queries, handlers, DTOs)
│   │   │   └── Transaction/     # Application transaction port
│   │   └── Infrastructure/      # Doctrine, API Platform, Redis, controllers
│   │       ├── ApiPlatform/     # Processors, providers, inputs, resources
│   │       ├── Controller/      # REST controllers (ReadApiController, SseController)
│   │       ├── Persistence/     # Doctrine entities, repositories, services
│   │       └── Redis/           # Redis event publisher, idempotency store
│   ├── tests/
│   │   ├── Unit/                # Domain & Application unit tests
│   │   ├── Integration/         # DB, Redis, handler integration tests
│   │   ├── Api/                 # GraphQL/HTTP endpoint tests
│   │   └── Concurrency/         # Parallel race-condition tests
│   └── config/
├── frontend-web/                # React 19 + Vite
│   └── src/components/          # PhysicianList, PhysicianCalendar
└── frontend-mobile/             # React Native (Expo)
    └── src/components/          # PhysicianList, PhysicianCalendar
```

## Known Issues

- **API Platform GraphQL input DTO denormalization**: Mutations with input DTOs containing an `id` field fail with IRI resolution errors. A custom `GraphQlInputDenormalizer` bypasses this. See `docs/api-platform-graphql-input-dto-limitation.md`.
- **API route priority**: API Platform auto-generates REST routes for Doctrine entities that can conflict with custom REST controllers (e.g., `/api/conflicts`). The custom controllers work correctly but API Platform's generated routes may intercept some requests during tests.
- **SSE uses blocking `Redis::subscribe()`**: The SSE stream blocks the PHP-FPM worker. This is acceptable for a reference implementation but would need async handling for production.

## Documentation

- `PROJECT_PROPOSITION.md` — Goals, features, scope guardrails
- `ARCHITECTURE_PLAN.md` — System design, data flow, API schema, database design
- `AGENTS.md` — Coding conventions, testing workflow, decisions log
- `IMPLEMENTATION_PROGRESS.md` — Phase tracker with verification log
- `docs/api-platform-graphql-input-dto-limitation.md` — API Platform GraphQL input DTO denormalization limitation and workaround
