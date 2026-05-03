# Implementation Status — Clinic Demo

> **Last verified**: 2026-05-02

## Phase Completion Matrix

All 8 implementation phases are complete.

| Phase | Description | Status | Tests |
|-------|-------------|--------|-------|
| 1 | Stabilize Baseline | Complete | PHPStan 0 errors, PHP-CS-Fixer clean, both frontends build |
| 2 | Transactional Booking | Complete | Idempotency replay, rollback-on-version-mismatch, concurrency (1 success / 1 conflict) |
| 3 | API Contract | Complete | Custom GraphQL mutations, REST fallback reads, 13 API tests |
| 4 | Scheduling Domain | Complete | Timezone conversion, DST gaps, availability exceptions, 92 unit tests |
| 5 | Conflict Lifecycle | Complete | Overlap detection, duplicate prevention, resolution, event-log assertions |
| 6 | Real-Time Sync | Complete | SSE heartbeat, backoff reconnect, cross-client event propagation |
| 7 | Simulation Mode | Complete | 5 scenarios in both web and mobile frontends |
| 8 | CI & Docs | Complete | GitHub Actions, isolated test DBs, AGENTS.md decisions log |

## Test Matrix

### Unit Tests (92 tests, 166 assertions)

| Category | File Count | Coverage |
|----------|-----------|----------|
| Domain Models | 11 | AppointmentSlot, Appointment, Conflict, Email, Patient, Physician, SlotStatus, TimeRange, AvailabilityRule, AvailabilityException, EntityId |
| Application Handlers | 7 | BookAppointmentHandler, CancelAppointmentHandler, FindAvailableSlotsHandler, GetAppointmentHandler, GetAppointmentEventsHandler, GetConflictsHandler, ResolveConflictHandler |
| Application DTOs | 1 | BookingResult |
| Infrastructure | 1 | DefaultAvailabilityEngine (timezone, DST, occupied filtering) |

Note: 10 PHPUnit notices reported (non-failing informational messages).

### Integration Tests (9 tests)

| Test | What It Verifies |
|------|-----------------|
| `BookingIdempotencyTest` | Same idempotency key returns cached result; different keys create separate appointments; rollback does not cache |
| `ConflictDetectionIntegrationTest` | Overlapping appointments generate conflict rows; duplicate prevention works; event store contains `conflict_detected` events |
| `SseCrossClientSyncTest` | Booking, cancellation, and conflict events are appended with proper payloads for SSE transmission; multi-booking scenarios generate distinct events |

### API Tests (13 tests)

| Test | What It Verifies |
|------|-----------------|
| `BookingTest` | GraphQL booking mutation succeeds, cancellation works, conflict resolution works |
| `ReadApiTest` | REST fallback endpoints return correct data (available-slots, appointments, conflicts, events) |
| `CorsTest` | Preflight CORS headers for localhost:3000 and localhost:5173 |

### Concurrency Tests (1 test)

| Test | What It Verifies |
|------|-----------------|
| `BookingConcurrencyTest` | Two parallel HTTP bookings to same slot: exactly 1 succeeds, 1 returns 409 |

## Static Analysis

| Tool | Scope | Result |
|------|-------|--------|
| PHPStan | `src/` at max level | 0 errors |
| PHP-CS-Fixer | `src/` | Clean (no violations) |
| TypeScript (web) | `frontend-web/` | Clean |
| TypeScript (mobile) | `frontend-mobile/` | Clean |

## Known Working Features

- Booking with optimistic locking (version check in WHERE clause)
- Idempotency key deduplication (Redis, 24h TTL, post-commit storage)
- Atomic transaction (appointment + slot version + event + conflict)
- Conflict detection (SQL overlap query, duplicate prevention)
- Conflict resolution (status transition, audit event)
- Availability engine (rule expansion, exception filtering, timezone conversion, DST handling)
- SSE real-time updates (heartbeat, backoff, cross-client propagation)
- Simulation mode (5 educational scenarios)
- CI pipeline (5 parallel jobs, isolated test databases)

## Known Limitations

| Limitation | Severity | Details |
|------------|----------|---------|
| GraphQL types hand-written | Low | No `@graphql-codegen` types; maintenance risk if schema changes |
| No pagination | Low | All queries use `first: 100`; fine for demo |
| Idempotency key non-deterministic | Low | Frontends generate fresh UUID per attempt; retries produce new keys |
| SSE blocks PHP-FPM worker | Medium | `Redis::subscribe()` is blocking; acceptable for demo, needs async for production |
| API Platform route priority | Low | Auto-generated REST routes can intercept custom controller paths |
| Client-side slot filtering | Low | Calendar fetches all physicians + all slots, filters in JS |
| No Apollo error link | Low | Error handling done per-component |
| No React error boundary | Low | Unhandled errors crash the component tree |
| SimulationPanel uses `any` | Low | TypeScript safety bypassed in mobile simulation results |

## Verification Commands

```bash
# All checks (run in order)
cd backend && vendor/bin/phpstan analyse src --level=max
cd backend && vendor/bin/php-cs-fixer fix --dry-run --diff src/
cd backend && php bin/phpunit tests/Unit
cd backend && php bin/phpunit tests/Integration
cd backend && php bin/phpunit tests/Api
cd backend && php bin/phpunit tests/Concurrency
cd frontend-web && npm run build
cd frontend-mobile && npx tsc --noEmit
```
