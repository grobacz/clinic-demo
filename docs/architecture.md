# Architecture — Clinic Demo

> **Last verified**: 2026-05-02 — Documents the actual implementation, not the original plan.

## System Architecture

```
┌─────────────────┐       ┌─────────────────┐
│  React Web App  │       │  React Native   │
│  (localhost:3k) │       │  (Expo Metro)   │
└────────┬────────┘       └────────┬────────┘
         │                         │
         │ GraphQL (port 8082)     │ GraphQL (port 8082)
         │ SSE (port 8082)         │ SSE (port 8082)
         │                         │
┌────────┴─────────────────────────┴────────┐
│           Nginx (Alpine) :80              │
│           → PHP-FPM (Symfony 7)           │
│  ┌──────────────┐  ┌──────────────────┐   │
│  │ API Platform │  │ REST Controllers │   │
│  │ GraphQL      │  │ ReadApiController│   │
│  │ Processors   │  │ SseController    │   │
│  └──────┬───────┘  │ SimulationCtrl   │   │
│         │          └────────┬─────────┘   │
│  ┌──────┴──────────────────┴──────────┐   │
│  │  Application Layer (CQRS handlers) │   │
│  │  BookAppointmentHandler            │   │
│  │  CancelAppointmentHandler          │   │
│  │  FindAvailableSlotsHandler         │   │
│  │  ResolveConflictHandler            │   │
│  └──────────────┬─────────────────────┘   │
│  ┌──────────────┴─────────────────────┐   │
│  │  Domain Layer (pure PHP)           │   │
│  │  Entities, Value Objects, Events   │   │
│  └──────────────┬─────────────────────┘   │
│  ┌──────────────┴─────────────────────┐   │
│  │  Infrastructure (adapters)         │   │
│  │  Doctrine ORM │ Redis │ EventStore │   │
│  └────────────────────────────────────┘   │
└───────────────────────────────────────────┘
         │                      │
    ┌────┴─────┐          ┌─────┴────┐
    │PostgreSQL│          │  Redis   │
    │  :5432   │          │  :6379   │
    └──────────┘          └──────────┘
```

## Backend Layered Architecture

The Symfony application follows a dependency direction: Infrastructure → Application → Domain.

| Layer | Location | Contents |
|-------|----------|----------|
| **Domain** | `src/Domain/` | 15 entities/VOs, 5 domain events, 6 repository interfaces, 2 service interfaces, 5 exception types. Pure PHP — no framework dependencies. |
| **Application** | `src/Application/` | 3 commands, 4 queries, 7 handlers, 1 DTO, 2 interfaces (TransactionRunner, EventPublisher). CQRS pattern. |
| **Infrastructure** | `src/Infrastructure/` | 8 Doctrine entities, 5 Doctrine repositories, 3 API Platform processors, 4 providers, 3 input DTOs, 1 output resource, 1 GraphQL denormalizer, 5 controllers, Redis adapters, seed command. |
| **API Platform Resources** | `src/ApiResource/` | 4 marker classes (Appointment, AppointmentEvent, AvailableSlot, Conflict) that expose Doctrine entities to GraphQL. |

### Legacy Placeholder Directories

Three directories at `src/Entity/`, `src/Repository/`, `src/Controller/` contain only `.gitignore` files. All code lives under `src/Infrastructure/` and `src/ApiResource/`.

## Data Model (Actual Schema)

Tables managed via Doctrine Migrations:

| Table | Columns | Indexes |
|-------|---------|---------|
| `physician` | id (UUID), name, timezone | PK |
| `appointment_slot` | id (UUID), physician_id, start_time (TIMESTAMPTZ), end_time (TIMESTAMPTZ), version (INT), status | PK, UQ(physician_id, start_time), IDX(physician_id, start_time) |
| `appointment` | id (UUID), slot_id (UQ FK), patient_name, patient_email, idempotency_key (UQ), created_at | PK, IDX(idempotency_key), IDX(slot_id) |
| `appointment_event` | id (UUID), appointment_id (FK), type, payload (JSONB), recorded_at | PK, IDX(appointment_id, recorded_at) |
| `conflict` | id (UUID), appointment_id_a (FK), appointment_id_b (FK), detected_at, status, resolved_at | PK, CHECK(appointment_id_a < appointment_id_b) |
| `availability_rule` | id (UUID), physician_id (FK), day_of_week, start_time (TIME), end_time (TIME), valid_from, valid_to | PK |
| `availability_exception` | id (UUID), physician_id (FK), date, is_available, reason | PK |
| `doctrine_migration_versions` | version, executed_at | PK |

Note: `conflict` table does NOT have a denormalized `physician_id` column despite the original plan suggesting it. Queries join through `appointment_slot`.

## API Surface (Actual)

### GraphQL Mutations (Custom via API Platform Processors)

| Mutation | Input | Output | Processor |
|----------|-------|--------|-----------|
| `bookAppointment(input: BookAppointmentInput!)` | physicianId, slotId, patientName, patientEmail, idempotencyKey, expectedVersion | BookAppointmentOutput (id, slotId, patientName, patientEmail) | BookAppointmentProcessor |
| `cancelAppointment(input: CancelAppointmentInput!)` | id | Appointment | CancelAppointmentProcessor |
| `resolveConflict(input: ResolveConflictInput!)` | id | Conflict | ResolveConflictProcessor |

### GraphQL Queries

| Query | Type | Implementation |
|-------|------|----------------|
| `doctrinePhysicians(first: Int)` | Doctrine entity | API Platform auto-generated |
| `doctrineAppointmentSlots(first: Int)` | Doctrine entity | API Platform auto-generated |
| `availableSlots(physicianId, from, to)` | Custom | AvailableSlotsProvider → FindAvailableSlotsHandler |
| `appointment(id)` | Custom | AppointmentProvider → GetAppointmentHandler |
| `conflicts(physicianId, status)` | Custom | ConflictsProvider → GetConflictsHandler |
| `appointmentEvents(appointmentId, from, to)` | Custom | AppointmentEventsProvider → GetAppointmentEventsHandler |

### REST Endpoints (Custom Controllers)

| Method | Path | Controller | Auth |
|--------|------|------------|------|
| GET | `/api/physicians/{id}/available-slots` | ReadApiController | JWT |
| GET | `/api/appointments/{id}` | ReadApiController | JWT |
| GET | `/api/appointments/{id}/events` | ReadApiController | JWT |
| GET | `/api/conflicts` | ReadApiController | JWT |
| POST | `/api/appointments/book` | BookAppointmentController | JWT |
| POST | `/api/appointments/{id}/cancel` | CancelAppointmentController | JWT |
| GET | `/events/{physicianId}` | SseController | None |
| POST/GET | `/api/simulation/*` | SimulationController | None |

### SSE Event Format

```
event: SLOT_BOOKED
data: {"slotId":"uuid","appointmentId":"uuid","patientName":"...","version":2}

event: SLOT_CANCELLED
data: {"slotId":"uuid","appointmentId":"uuid","version":3}

event: CONFLICT_DETECTED
data: {"conflictId":"uuid","appointmentIdA":"uuid","appointmentIdB":"uuid"}
```

SSE controller features: 30s heartbeat, 15min max duration, `connection_aborted()` detection, `pcntl_signal` graceful shutdown. Nginx SSE location block disables buffering, extends timeout to 900s.

## Key Implementation Patterns

### Transactional Booking Flow

1. Check Redis idempotency key (outside transaction)
2. `TransactionRunner->run()` wraps: slot fetch → appointment creation → slot version update → event append → conflict detection
3. On success: store idempotency result in Redis, publish to Redis pub/sub
4. On optimistic lock failure: rollback, return 409 with current version

### Optimistic Locking

Raw SQL UPDATE with version check: `UPDATE appointment_slot SET status=?, version=version+1 WHERE id=? AND version=?`. Returns affected row count; 0 rows = conflict.

### Idempotency

Redis key `idempotency:{key}` with 24h TTL (SETEX). Result stored AFTER transaction commit to avoid false positives on crash.

### Conflict Detection

SQL join query finds overlapping appointments for same physician. `ConflictRepository.existsBetween()` prevents duplicate rows. `ConflictDetected` domain event appended to EventStore AND published via Redis.

### Availability Engine

`DefaultAvailabilityEngine` expands rules from physician-local time to UTC. DST gaps: slots skipped. DST overlaps: first occurrence used. Results cached in Redis for 5min, invalidated on booking/cancellation.

### GraphQL Input DTO Workaround

API Platform's `ItemNormalizer` treats input DTO `id` fields as IRI references. `GraphQlInputDenormalizer` (priority 64) intercepts and delegates to `ObjectNormalizer`. See `docs/api-platform-graphql-input-dto-limitation.md`.

## Frontend Architecture

Both frontends share the same component structure but use platform-specific libraries:

| Component | Web | Mobile |
|-----------|-----|--------|
| PhysicianList | react-router Link cards | FlatList with TouchableOpacity |
| PhysicianCalendar | 3-column grid, modal booking | 2-column FlatList, Modal booking |
| SimulationPanel | Fixed bottom-right panel | FAB → bottom-sheet modal |
| useRealtimeUpdates | native EventSource | react-native-sse EventSource |
| Apollo Client | HttpLink → localhost:8082 | Platform-aware URI (10.0.2.2 for Android) |

### Shared Limitations

- No generated GraphQL types (hand-written inline)
- No pagination (all queries use `first: 100`)
- No authentication link in Apollo client
- No error boundary
- Client-side filtering of slots by physicianId (fetches all, filters in JS)
- Idempotency key generated fresh per attempt (`crypto.randomUUID()` / `Math.random()`), not deterministic for retries
