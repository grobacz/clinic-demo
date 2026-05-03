# Project Overview — Clinic Demo

> **Last verified**: 2026-05-02

## Purpose

A full-stack reference implementation demonstrating hard backend scheduling problems: optimistic locking, idempotency, conflict detection, event-sourced audit logs, and real-time cross-client synchronization. Paired with thin React (web) and React Native (mobile) demonstration frontends.

## What Is Actually Implemented

All 8 phases from the original implementation plan are **complete and verified**:

| Phase | Status | Verification |
|-------|--------|-------------|
| 1. Stabilize Baseline | Complete | PHPStan max (0 errors), PHP-CS-Fixer (clean), both frontends build |
| 2. Transactional Booking | Complete | Integration tests for idempotency replay, rollback, concurrency |
| 3. API Contract | Complete | Custom GraphQL mutations (`bookAppointment`, `cancelAppointment`, `resolveConflict`), REST fallback reads, API tests |
| 4. Scheduling Domain | Complete | Timezone conversion, DST gap handling, availability exceptions, unit + integration tests |
| 5. Conflict Lifecycle | Complete | Overlap detection, duplicate prevention, resolution, event-log assertions |
| 6. Real-Time Sync | Complete | SSE with heartbeat, exponential backoff, Apollo cache refetch, cross-client tests |
| 7. Simulation Mode | Complete | 5 scenarios (double-booking, conflict injection, DST, idempotency, cross-client race) in both frontends |
| 8. CI & Docs | Complete | GitHub Actions workflow with isolated test databases, all checks passing |

## Tech Stack (Actual)

| Layer | Technology | Version |
|-------|------------|---------|
| Backend | Symfony 7 + API Platform | PHP 8.3 |
| Database | PostgreSQL 16 | Alpine image |
| Cache / PubSub | Redis 7 | Alpine image |
| API | GraphQL (API Platform) + REST fallback | — |
| Real-time | SSE over Redis pub/sub | — |
| Web frontend | React 19 + Vite 8 + TypeScript 6 | react-router-dom 7 |
| Mobile frontend | React Native 0.81 + Expo 54 | TypeScript 5.9 |
| Testing | PHPUnit 12.5 | 92 unit, 9 integration, 13 API, 1 concurrency |
| Static analysis | PHPStan max level + phpstan-doctrine + phpstan-phpunit | 0 errors |
| Code style | PHP-CS-Fixer 3.95 | Clean |
| CI | GitHub Actions | 5 parallel jobs |

## Project Structure (Actual)

```
clinic-demo/
├── README.md                          # Quick start, API reference
├── PROJECT_PROPOSITION.md             # Original goals (reduced — see docs/)
├── ARCHITECTURE_PLAN.md               # Original design (reduced — see docs/)
├── IMPLEMENTATION_PROGRESS.md         # Phase tracker (reduced — see docs/)
├── AGENTS.md                          # Coding conventions, workflow
├── docs/
│   ├── project-overview.md            # This file — actual state and objectives
│   ├── architecture.md                # Real implementation architecture
│   ├── implementation-status.md       # Current completion state and test matrix
│   ├── drift-report.md                # Gap analysis: plan vs. reality
│   └── api-platform-graphql-input-dto-limitation.md
├── .github/workflows/ci.yml           # CI pipeline
├── docker-compose.yml                 # Dev environment (6 services)
├── backend/                           # Symfony application (83 PHP files)
│   ├── src/
│   │   ├── ApiResource/               # 4 GraphQL resource markers
│   │   ├── Domain/                    # 28 files: models, VOs, events, interfaces
│   │   ├── Application/               # 17 files: commands, handlers, DTOs
│   │   └── Infrastructure/            # 33 files: Doctrine, API Platform, Redis, controllers
│   ├── tests/                         # 25 test files, 89 test methods
│   └── config/
├── frontend-web/                      # React 19 + Vite (4 components, 1 hook)
│   └── src/
│       ├── components/                # PhysicianList, PhysicianCalendar, SimulationPanel
│       └── hooks/                     # useRealtimeUpdates (SSE)
└── frontend-mobile/                   # React Native + Expo (4 components, 1 hook)
    └── src/
        ├── components/                # PhysicianList, PhysicianCalendar, SimulationPanel
        └── hooks/                     # useRealtimeUpdates (SSE via react-native-sse)
```

## Quick Start

```bash
docker compose up -d
docker compose exec php php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec php php bin/console app:seed-data

# Web: http://localhost:3000
# Mobile: cd frontend-mobile && npx expo start
# GraphQL: http://localhost:8082/api/graphql
# SSE: http://localhost:8082/events/{physicianId}
```

## Non-Goals (Enforced)

No payments, no notifications, no multi-tenancy, no authentication, no rate limiting. Frontends are intentionally thin demonstration clients.
