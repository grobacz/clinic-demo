# Implementation Progress Tracker

> **Status**: All 8 phases complete. See `docs/implementation-status.md` for current test matrix and verification commands.

## Phase Summary

| Phase | Description | Status |
|-------|-------------|--------|
| 1 | Stabilize Baseline | Complete — PHPStan 0 errors, PHP-CS-Fixer clean, both frontends build |
| 2 | Transactional Booking | Complete — Atomic transaction, idempotency post-commit, concurrency test |
| 3 | API Contract | Complete — Custom GraphQL mutations, REST fallback, 13 API tests |
| 4 | Scheduling Domain | Complete — Timezone conversion, DST handling, availability engine tests |
| 5 | Conflict Lifecycle | Complete — Detection, duplicate prevention, resolution, event-log assertions |
| 6 | Real-Time Sync | Complete — SSE heartbeat, backoff reconnect, cross-client verification |
| 7 | Simulation Mode | Complete — 5 scenarios in web and mobile frontends |
| 8 | CI & Docs | Complete — GitHub Actions, isolated test DBs, documentation |

## Verification Log (Key Milestones)

- **2026-04-30**: Baseline stabilization — fixed PHPStan, PHP-CS-Fixer, frontend builds
- **2026-04-30**: Transactional booking — `TransactionRunner` port, post-commit idempotency/Redis publish
- **2026-04-30**: Concurrency test — `curl_multi` parallel booking proves exactly 1 success / 1 conflict
- **2026-05-01**: Custom GraphQL mutations — `bookAppointment`, `cancelAppointment`, `resolveConflict`
- **2026-05-01**: Availability engine — timezone conversion, DST gap skipping, Redis caching
- **2026-05-01**: Conflict lifecycle — duplicate prevention, `ConflictDetected` event store + Redis publish
- **2026-05-01**: SSE hardening — 30s heartbeat, 15min max duration, disconnect detection, Nginx config
- **2026-05-02**: Simulation mode — `SimulationController` + `SimulationPanel` in both frontends
- **2026-05-02**: CI pipeline — 5 parallel jobs, isolated `clinic_test` database per job
- **2026-05-02**: GraphQL input DTO fix — `GraphQlInputDenormalizer` bypasses API Platform IRI resolution

## Current Test Counts

| Suite | Tests | Assertions | Status |
|-------|-------|-----------|--------|
| Unit | 92 | 166 | Pass (10 notices) |
| Integration | 9 | — | Pass |
| API | 13 | — | Pass |
| Concurrency | 1 | — | Pass |

## Documentation

- `docs/implementation-status.md` — Full test matrix, known limitations, verification commands
- `docs/drift-report.md` — Plan vs. reality gap analysis
