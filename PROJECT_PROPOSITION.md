# Clinic Demo — Project Proposition

> **Status**: All phases complete. See `docs/project-overview.md` for actual state, `docs/drift-report.md` for plan-vs-reality analysis.

## Goal

Build a full-stack booking system demonstrating real-world scheduling backend concerns — transactions, conflict resolution, optimistic locking, and event-sourced audit logs — paired with thin React and React Native frontends. A runnable, observable reference implementation.

## Core Features (All Implemented)

1. **Optimistic Locking** — Slot version check in WHERE clause; 409 on mismatch
2. **Idempotent Bookings** — Redis key deduplication, 24h TTL, post-commit storage
3. **Conflict Detection** — SQL overlap query, duplicate prevention, resolution workflow
4. **Event-Sourced Audit Log** — Append-only `appointment_event` table, queryable by appointment
5. **Availability Engine** — Rule expansion, exceptions, timezone conversion, DST handling
6. **Cancellation** — Reopens slot, appends audit event, no hard deletes
7. **Real-Time Sync** — SSE over Redis pub/sub, both frontends update live
8. **Simulation Mode** — 5 educational scenarios (double-booking, conflict injection, DST, idempotency, cross-client race)

## Stack

| Layer | Technology |
|-------|------------|
| Backend | Symfony 7 (PHP 8.3) |
| Database | PostgreSQL 16 |
| Cache / PubSub | Redis |
| API | GraphQL (API Platform) + REST fallback |
| Web frontend | React 19 + Vite 8 |
| Mobile frontend | React Native 0.81 (Expo 54) |
| Real-time | SSE over Redis pub/sub |
| Testing | PHPUnit 12.5 (92 unit, 9 integration, 13 API, 1 concurrency) |
| CI | GitHub Actions (5 parallel jobs) |

## Non-Goals

No payments, no notifications, no multi-tenancy, no authentication enforcement, no rate limiting. Frontends are thin demo clients.

## Documentation

- `docs/project-overview.md` — Actual project state, structure, quick start
- `docs/architecture.md` — Real implementation architecture, API surface, data model
- `docs/implementation-status.md` — Test matrix, verification commands, known limitations
- `docs/drift-report.md` — Categorized gap analysis: plan vs. reality (3 critical, 4 high, 5 medium, 8 low)
- `docs/api-platform-graphql-input-dto-limitation.md` — Known workaround for API Platform
