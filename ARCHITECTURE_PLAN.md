# Clinic Demo — Architecture Plan

> **Status**: Implemented. See `docs/architecture.md` for the actual implementation details, `docs/drift-report.md` for deviations from this plan.

## System Overview

Three runtime components: Symfony 7 backend, React 19 web frontend, React Native 0.81 mobile frontend. Primary API is GraphQL via API Platform with REST fallback. Real-time via SSE over Redis pub/sub.

## Layered Architecture

```
Infrastructure → Application → Domain
```

| Layer | Location | Purpose |
|-------|----------|---------|
| Domain | `src/Domain/` | Pure PHP: entities, value objects, domain events, repository interfaces |
| Application | `src/Application/` | CQRS: commands, queries, handlers, DTOs |
| Infrastructure | `src/Infrastructure/` | Adapters: Doctrine, API Platform processors/providers, Redis, controllers |

## Key Decisions

| Decision | Rationale |
|----------|-----------|
| Optimistic locking at slot level | Version check in WHERE clause; raw SQL for atomicity |
| Idempotency via Redis (post-commit) | 24h TTL; stored after transaction to avoid false positives |
| Event sourcing for audit only | Operational state in relational tables; event log is append-only audit trail |
| SSE over WebSockets | One-way push sufficient; native auto-reconnect; simpler infra |
| Redis over Kafka/RabbitMQ | Single container covers pub/sub + cache; sufficient for demo throughput |
| CQRS-lite | Commands and queries separated at handler level; reads may bypass domain |
| Transaction via application port | `TransactionRunner` interface keeps Doctrine out of handlers |

## Data Model

8 tables: `physician`, `appointment_slot`, `appointment`, `appointment_event`, `conflict`, `availability_rule`, `availability_exception`, `doctrine_migration_versions`.

See `docs/architecture.md` for full schema details and indexes.

## API Surface

- **GraphQL mutations**: `bookAppointment(input)`, `cancelAppointment(input)`, `resolveConflict(input)`
- **GraphQL queries**: `doctrinePhysicians`, `doctrineAppointmentSlots`, `availableSlots`, `appointment`, `conflicts`, `appointmentEvents`
- **REST fallback**: Read endpoints under `/api/`, simulation under `/api/simulation/`, SSE at `/events/{physicianId}`

See `docs/architecture.md` for full endpoint table and SSE event format.

## Concurrency Model

1. Idempotency check (Redis, outside transaction)
2. Transaction: slot fetch → appointment create → slot version update → event append → conflict detect
3. Post-commit: store idempotency result, publish to Redis pub/sub
4. SSE forwards to connected clients

## Frontend Architecture

Both frontends share component structure: `PhysicianList`, `PhysicianCalendar`, `SimulationPanel`, `useRealtimeUpdates` hook. Apollo Client for GraphQL, native EventSource (web) / react-native-sse (mobile) for SSE.

## Documentation

- `docs/architecture.md` — Full implementation architecture, API surface, data model, patterns
- `docs/drift-report.md` — 20 categorized deviations from this plan (3 critical, 4 high, 5 medium, 8 low)
