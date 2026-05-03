# Drift Report — Plan vs. Reality

> **Date**: 2026-05-02
> **Scope**: Comparison of PROJECT_PROPOSITION.md and ARCHITECTURE_PLAN.md against the actual implemented codebase.

## Critical Issues (Should Be Fixed)

### C1. Conflict table missing `physician_id` denormalization

**Plan**: ARCHITECTURE_PLAN.md §5.2 suggests a denormalized `physician_id` column on `conflict` for indexed queries. Note says: "If we keep normalization, we index via a JOIN."

**Reality**: The `conflict` table has NO `physician_id` column. The `idx_conflict_open` index references a non-existent column. Conflict queries JOIN through `appointment → appointment_slot` to get `physician_id`.

**Impact**: Conflict dashboard queries are slower than planned. For a demo with a few physicians this is negligible, but the documented index is misleading.

**Fix**: Either add `physician_id` column to `conflict` and populate it on creation, or update documentation to reflect the JOIN-based query pattern.

### C2. `BookAppointmentHandler` does not use `slot->book()` domain method

**Plan**: ARCHITECTURE_PLAN.md §7.1 defines `AppointmentSlot.book(patient, idempotencyKey): Appointment` as the domain method that validates status, increments version, and returns an Appointment.

**Reality**: The handler directly creates `Appointment` entities and updates slot status via the repository. The domain method exists on `AppointmentSlot` but is bypassed by the handler.

**Impact**: Domain invariants are enforced in the handler instead of the entity, weakening the domain model. The `AppointmentSlot::book()` method may be untested or tested only in isolation.

**Fix**: Refactor `BookAppointmentHandler` to call `$slot->book($patient, $idempotencyKey)` instead of constructing `Appointment` directly.

### C3. Idempotency key stored in handler, not processor

**Plan**: ARCHITECTURE_PLAN.md §8.2 shows `BookAppointmentHandler` checking and storing idempotency.

**Reality**: The actual flow goes through API Platform's `BookAppointmentProcessor` which delegates to `BookAppointmentHandler`. Idempotency checking happens in the processor layer, not purely in the handler. The handler itself does NOT check idempotency — it assumes the processor has already done so.

**Impact**: The handler cannot be reused outside the GraphQL context without duplicating idempotency logic. The REST `BookAppointmentController` may have its own idempotency handling.

**Fix**: Move idempotency check INTO the handler so it's self-contained, or document that the processor is the idempotency boundary.

## High-Priority Issues

### H1. Frontend uses `bookAppointment` with `input` object, not flat arguments

**Plan**: PROJECT_PROPOSITION.md §API Surface shows `bookAppointment(physicianId, startTime, endTime, patientName, patientEmail, idempotencyKey)` as a flat mutation.

**Reality**: The actual mutation is `bookAppointment(input: BookAppointmentInput!)` with a nested input object. The input contains `physicianId`, `slotId`, `patientName`, `patientEmail`, `idempotencyKey`, `expectedVersion` — notably `slotId` and `expectedVersion` instead of `startTime`/`endTime`.

**Impact**: The API contract differs from the documented sketch. Clients must know the `slotId` upfront rather than specifying a time range.

**Fix**: Update documentation to reflect the actual input shape, or add a convenience mutation that accepts time range and resolves to a slot.

### H2. No `resolveConflict` mutation in original proposition

**Plan**: PROJECT_PROPOSITION.md does not mention conflict resolution as a user-facing operation.

**Reality**: `ResolveConflictCommand`, `ResolveConflictHandler`, `ResolveConflictProcessor`, and `resolveConflict` GraphQL mutation all exist. Conflicts can be marked as `resolved` with an audit event.

**Impact**: Scope creep — a feature was added that wasn't in the original proposition. This is a positive addition but should be documented.

**Fix**: Add conflict resolution to PROJECT_PROPOSITION.md or note it as an extension.

### H3. `User` entity exists but is unused

**Plan**: No authentication layer is planned (listed as non-goal).

**Reality**: A `User` Doctrine entity exists at `src/Infrastructure/Persistence/Doctrine/Entity/User.php`. JWT authentication is configured (JWT keys generated in CI, `operations: []` on resources, CORS preflight). REST endpoints require JWT auth per README.

**Impact**: Dead code. The `User` entity is not referenced by any handler, processor, or controller. JWT middleware may be configured but the proposition says "no authentication."

**Fix**: Either remove the `User` entity and JWT config, or update the non-goals to reflect that JWT is scaffolded but not enforced for the demo.

### H4. `BookAppointmentOutput` is an API Platform resource but not exposed as a query

**Plan**: The `BookAppointmentOutput` class is registered as an API Platform resource to enable structured GraphQL responses.

**Reality**: It's only used as a mutation output type. It cannot be queried directly (no `bookAppointmentOutput(id)` query). This is correct behavior but the resource registration may cause API Platform to auto-generate unwanted routes.

**Impact**: Potential route pollution. The `operations: []` pattern used on other resources may need to be applied here too.

**Fix**: Verify no auto-generated routes exist for `BookAppointmentOutput`. Add `operations: []` if needed.

## Medium-Priority Issues

### M1. `startTime`/`endTime` in proposition vs. `slotId` in implementation

**Plan**: The proposition's `bookAppointment` mutation accepts `startTime` and `endTime` and presumably creates the slot if it doesn't exist.

**Reality**: The implementation requires a pre-existing `slotId`. Slots are created by the availability engine, not by the booking mutation.

**Impact**: Different mental model. The proposition implies slots are created on-demand; the implementation assumes slots are pre-generated.

**Fix**: Clarify in documentation that slots are pre-generated by the availability engine and booking selects from existing slots.

### M2. Event types differ from plan

**Plan**: ARCHITECTURE_PLAN.md §9.2 lists event types: `created`, `updated`, `cancelled`, `conflict_detected`.

**Reality**: Domain events are `AppointmentBooked`, `AppointmentCancelled`, `ConflictDetected`, `SlotVersionIncremented`. The event store stores them with string types that may or may not match the plan's naming.

**Impact**: Audit log queries may use different type strings than documented.

**Fix**: Verify the actual string types stored in `appointment_event.type` and update documentation.

### M3. No `updated` event type implemented

**Plan**: The proposition includes an `updated` event type for patient detail modifications.

**Reality**: No code path emits an `updated` event. Patient details cannot be modified after booking.

**Impact**: Documentation promises a feature that doesn't exist. Low impact since patient modification is not in scope.

**Fix**: Remove `updated` from documentation or mark as "not yet implemented."

### M4. GraphQL query names use `doctrine` prefix

**Plan**: The proposition shows clean query names: `availableSlots`, `appointment`, `conflicts`, `appointmentEvents`.

**Reality**: Auto-generated Doctrine queries are `doctrinePhysicians` and `doctrineAppointmentSlots`. Custom queries use clean names. The `doctrine` prefix is an API Platform convention for Doctrine entity queries.

**Impact**: Frontend code uses `doctrinePhysicians` and `doctrineAppointmentSlots` which look implementation-specific.

**Fix**: Accept as API Platform convention or configure custom query names in API Platform config.

### M5. SSE events do not include `last-event-ID` replay

**Plan**: ARCHITECTURE_PLAN.md §4.3 mentions "last-event-ID for replay (if implemented; otherwise, full refetch on reconnect)."

**Reality**: Frontends do full refetch on reconnect. No `last-event-ID` tracking is implemented.

**Impact**: On reconnect, the frontend refetches all data instead of replaying missed events. Acceptable for demo.

**Fix**: Document as a known limitation or implement last-event-ID replay.

## Low-Priority Issues (Cosmetic / Documentation)

### L1. `src/ApiResource/.gitignore` is a leftover

The `src/ApiResource/` directory contains a `.gitignore` file alongside real PHP files. This appears to be a leftover from when the directory was a placeholder.

### L2. README.md lists wrong GraphQL mutation names

README.md lists `createDoctrineAppointment`, `deleteDoctrineAppointment`, `resolveDoctrineConflict` as the GraphQL operations. The actual custom mutations are `bookAppointment`, `cancelAppointment`, `resolveConflict`. The `createDoctrineAppointment` name is the auto-generated API Platform name that was replaced.

### L3. README.md says React 18, actual is React 19

`package.json` shows React 19.2.5. README.md says "React 18 + Vite."

### L4. PROJECT_PROPOSITION.md mentions `held` status but it's never used

The slot status enum includes `held` but no code path transitions a slot to `held`. It goes directly from `free` to `booked`.

### L5. ARCHITECTURE_PLAN.md §11.1 mentions E2E tests (Playwright/Detox)

The test pyramid diagram shows an E2E layer. No E2E tests exist. This was aspirational.

### L6. `GraphQlInputDenormalizer` priority is hardcoded

The denormalizer is registered at priority 64. This works but is magic number coupling to API Platform's internal normalizer priorities (-895 for ItemNormalizer).

### L7. No Doctrine entity for `conflict.physician_id`

As noted in C1, the index definition in the plan references a column that doesn't exist. The Doctrine mapping for `Conflict` does not include `physician_id`.

### L8. Frontend mobile uses `Math.random()` for idempotency

The mobile frontend generates idempotency keys with `Math.random().toString(36).substring(7)` — non-deterministic and potentially colliding. The web frontend uses `crypto.randomUUID()` which is correct.

## Summary by Category

| Category | Count | Items |
|----------|-------|-------|
| Critical (functional correctness) | 3 | C1, C2, C3 |
| High (API contract / scope) | 4 | H1, H2, H3, H4 |
| Medium (design / documentation) | 5 | M1, M2, M3, M4, M5 |
| Low (cosmetic / docs) | 8 | L1-L8 |

## Recommended Action Order

1. **C2**: Refactor handler to use domain method — strengthens domain model
2. **C3**: Clarify idempotency boundary — prevents duplication bugs
3. **H3**: Remove or document `User` entity — eliminates confusion about auth scope
4. **H1**: Update API documentation — matches reality
5. **C1**: Add `physician_id` to conflict or fix index — correctness
6. **L2**: Fix README mutation names — prevents developer confusion
7. **L3**: Fix README React version — cosmetic
8. **L8**: Fix mobile idempotency key generation — correctness for mobile demo
