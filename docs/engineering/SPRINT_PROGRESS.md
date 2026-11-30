# Sprint Progress Tracking

## Project Overview: Garment ERP Core (Laravel / PHP)

- **System**: Garment ERP Core
- **Backend Framework**: Laravel 13.x (PHP 8.5.x)
- **Database**: PostgreSQL (canonical database: `garment_erp`; Neon development database: `teemant_konveksi`)
- **Frontend**: React + Vite + TypeScript (Single Page Application in `apps/web/`)
- **Architecture**: Headless Modular Monolith, REST API (`/api/v1`)
- **Current Position**: **Milestone 2 COMPLETED** → **Milestone 3 IN PROGRESS** — **Task 3.3.2 COMPLETED** → **Task 3.3.3 PENDING: Order Image Upload Lifecycle**

---

### Milestone 0: Environment & Documentation Baseline (COMPLETED)
- **Status**: `COMPLETED`
- **Completed Deliverables**:
  - Verified Fedora Linux 44 environment, PHP 8.5.12 runtime, Composer 2.11.1, PostgreSQL 18.6 client CLI, Node.js v22.23.4, and npm 10.9.9.
  - Documented ADR `0003-BACKEND-LARAVEL-MIGRATION.md` formalizing the transition to Laravel 13.x (PHP 8.5.x) and updated the ADR registry index.
  - Harmonized outdated Go references across `GEMINI.md`, `skills/mentor/SKILL.md`, and `docs/architecture/decisions/0001-FRONTEND-STACK.md`.
  - Removed obsolete Go sprint and challenge records to maintain focus on the active Laravel implementation roadmap.
  - Established `.env.example` and `.gitignore` baseline for Laravel ERP Core.
  - Maintained `apps/api/` as completely empty in accordance with strict project constraints.
- **Verification**:
  - Environment checks executed cleanly.
  - Git diff verifies documentation consistency with zero active Go references.

---

### Milestone 1: Laravel ERP Core Bootstrap & Health Foundation (Sprint 0)
- **Status**: `COMPLETED`
- **Progress**:
  - **Task 1.1 (Laravel Application Scaffolding)**: `COMPLETED` — Scaffolded Laravel 13.40.0 on PHP 8.5.12 in `apps/api/`.
  - **Task 1.2 (PostgreSQL Connection Configuration)**: `COMPLETED` — Configured the `pgsql` driver for the Neon development database `teemant_konveksi` with SSL; the canonical database name remains `garment_erp`. Verified connectivity via `migrate:status`.
  - **Task 1.3 (Liveness Endpoint GET /health)**: `COMPLETED` — Registered `GET /health` in `routes/web.php` returning `200 OK` with JSON `{"status":"ok"}`; verified via `route:list`.
  - **Task 1.4 (API Error Handling Baseline)**: `COMPLETED` — Configured JSON exception handling in `bootstrap/app.php` for `api/*` routes; verified 404 returns `{"message":"Resource not found"}` with `application/json`.
  - **Task 1.5 (Automated Test & Verification)**: `COMPLETED` — Created `tests/Feature/HealthTest.php` with 2 automated feature tests covering `/health` (200 JSON) and `/api/v1/*` 404 handler (404 JSON); 4/4 tests passing cleanly.
- **Scope**:
  - Initialize Laravel 13.x in `apps/api/` using PHP 8.5.
  - Configure PostgreSQL database connectivity profile.
  - Implement liveness endpoint `GET /health` returning HTTP 200 JSON payload.
  - Establish base API response envelope and error handling baseline.
  - Implement automated test for `GET /health`.

---

### Milestone 2: Authentication, Authorization & User Roles Foundation (Sprint 1)
- **Status**: `COMPLETED`
- **Progress**:
  - **Task 2.1 (User Model & Role Taxonomy)**: `COMPLETED` — Created `App\Enums\Role` (`OWNER`, `ADMIN`, `PPIC`, `PRODUCTION_STAFF`), added `role` column to `users` table migration, configured Enum casting and fillable attributes on `User` model, and executed migrations.
  - **Task 2.2 (API Token Authentication via Laravel Sanctum)**: `COMPLETED` — Installed Sanctum v4.3.3, implemented login, logout, and profile endpoints with Bearer token authentication; 10/10 tests passing.
  - **Task 2.3 (Role-Based Authorization Middleware)**: `COMPLETED` — Implemented `App\Http\Middleware\EnsureUserHasRole` using `App\Enums\Role`, registered `role` middleware alias in `bootstrap/app.php`, returning HTTP 403 Forbidden.
  - **Task 2.4 (Automated Tests for 401 & 403 Access Barriers)**: `COMPLETED` — Authored `tests/Feature/AuthorizationTest.php` testing all 4 roles against confirmed permission boundaries; 16/16 tests passing cleanly on SQLite in-memory.
- **Scope**:
  - User model and migrations for confirmed roles (`OWNER`, `ADMIN`, `PPIC`, `PRODUCTION_STAFF`).
  - API token authentication mechanism.
  - RBAC policy and middleware enforcement returning `401 Unauthorized` and `403 Forbidden`.
  - Automated tests verifying role access barriers.

---

### Milestone 3: Database Schema & Foundational Order Persistence (Sprint 2 – 3)
- **Status**: `IN PROGRESS`
- **Completed Tasks**:
  - **Tasks 3.2.1–3.2.7**: `COMPLETED` — Implemented the foundational customer, size, order, order-size, and order-image migrations, order status enum, and size seeder. Confirmed size baseline: `S`, `M`, `L`, and `XL` are `STANDARD`; additional sizes such as `XXL` are `CUSTOM`.
  - **Eloquent Models & Relationships**: `COMPLETED` — Implemented `Customer`, `Order`, `Size`, `OrderSize`, and `OrderImage` models with relationships matching the existing foreign keys. The order-size association uses the explicitly approved `OrderSize` model.
  - **Forward Database Migrations**: `COMPLETED` — Added nullable order customer snapshot columns, replaced the PostgreSQL order-size quantity check with `quantity >= 1`, and added the `order_upload_intents` migration with lifecycle states, B2 object key/version ID, lease owner/token/expiry, retry, error, and escalation fields. The new forward migrations are implemented in the repository; do not treat them as applied to Neon.
  - **Order Upload Intent Persistence & Lifecycle**: `COMPLETED` — Implemented the `OrderUploadIntent` model and status enum with transition validation, plus `OrderUploadIntentTransitionService` using database transactions and `lockForUpdate()`.
  - **StoreOrderRequest Validation (Task 3.3.1)**: `COMPLETED` — Added the Laravel FormRequest for the approved Order Intake contract, including customer-source shape, inline customer fields, CMT/FOB, size ID format/uniqueness, quantity >= 1, image limits, rejection of client-managed fields, and ADMIN authorization. It does not check reference existence or size active status; those checks belong to `OrderIntakeService`.
  - **OrderIntakeService Core Persistence (Task 3.3.2)**: `COMPLETED` — Resolves existing customers with `Customer::findOrFail()` or creates inline customers with `Customer::create()`. Validates existing-customer name, phone, and origin address without mutating customer records; missing customer/size references produce 404 exceptions, while inactive sizes produce 422 validation errors. Rejects partial size resolution unless all requested sizes exist and are active. Uses `DB::transaction()` to create an order with an `ORD-{ULID}` number, explicitly sets `OrderStatus::INTAKE`, persists immutable customer snapshots, and creates related `OrderSize` rows. Retries order-number collisions up to three attempts; exhaustion returns 409 Conflict. Failed transactions roll back new customers, orders, and order-size rows.
  - **Task 3.3.2 Verification**: SQLite — `php artisan test`: 80 passed, 308 assertions, 0 failures. PostgreSQL — `vendor/bin/phpunit -c phpunit.pgsql.xml --stop-on-error`: 87 passed, 343 assertions, 0 errors, 0 failures. `OrderIntakeServiceTest` covers 12 scenarios, including collision retry success and exhaustion after three attempts. `git diff --check` passed.
  - **Audits & Verification**: Initial migrations, models, enums, and relationships audits completed. The original schema migrations ran successfully on Neon; the four baseline PostgreSQL `CHECK` constraints passed and `SizeSeeder` idempotency was verified. Persistence, lifecycle transition, stale-model, PostgreSQL concurrency, and worker-process lifecycle tests are present, including SIGTERM/SIGKILL cleanup handling. Latest reported results: Order Intake request tests — 18 passed; `php artisan test` — 68 passed, 246 assertions; PostgreSQL suite via `phpunit.pgsql.xml` on isolated `garment_erp_test` — 57 passed, 177 assertions. The earlier Neon verification applies to the initial schema baseline only, not the forward migrations.
  - **Task Numbering Note**: The original repository task breakdown identifies Tasks 3.2.1–3.2.7 and contains no 3.3.x task IDs. Subsequent completed implementation work remains recorded by deliverable without retroactively assigning IDs. The continuation below introduces new 3.3.x IDs only for remaining work.
- **Remaining Work**:
  - **Order Intake API integration**: `PENDING` — `OrderController`, Order API routes, and endpoint-level feature tests remain. Planned endpoints are `POST /api/v1/orders`, `GET /api/v1/orders`, and `GET /api/v1/orders/{id}`. New endpoints use the approved `data` success and `message`/`errors` error envelopes; existing Auth endpoints remain unchanged.
  - Customer endpoints in the planned API inventory where required to support order intake.
  - Implement runtime upload and cleanup workers, including approved leases, retries, escalation, and B2 version-aware cleanup. Worker-process lifecycle tests are present; they do not represent completed cleanup worker implementation.
  - Synchronize `DATABASE_DESIGN.md`, `DATA_DICTIONARY.md`, and the ERD with the implemented migration fields `lease_token` and `object_version_id`.
  - **Next implementation step**: Task 3.3.3, Order Image Upload Lifecycle.
- **Known Migration Tracking Note**:
  - Four default Laravel migrations remain `Pending` although their tables exist in the database. This discrepancy is intentionally left unreconciled.
- **Unresolved Decisions**:
  - **Production type representation**: `UNDECIDED` (enum, constrained field, or reference entity); the current migration uses a constrained field.
  - **Cancellation workflow**: `UNDECIDED`; the `CANCELLED` order status exists, but its transitions and business consequences are not approved.
  - **API response conventions**: `data` success and `message`/`errors` for new endpoints are approved. Existing Auth endpoint shapes remain unchanged.
  - **Order number**: backend generates `ORD-{ULID}`; database uniqueness and collision retry are required.
  - **Size baseline**: `S`, `M`, `L`, and `XL` are `STANDARD`; additional sizes such as `XXL` are `CUSTOM`, as recorded in `BUSINESS_RULES.md` and `DATABASE_DESIGN.md`.
  - **Database access strategy**: remains `UNDECIDED` project-wide in `DATABASE_DESIGN.md`; the completed Eloquent models record implementation for this task only.
  - **Implementation checks (not open business decisions)**: select lease duration/renewal and scheduler cadence; verify B2 version-aware deletion and missing-object handling during worker integration.
- **Scope**:
  - Native Laravel migrations for `customers`, `sizes`, `orders`, `order_sizes`, `order_images`.
  - Order Intake endpoints: `POST /api/v1/orders`, `GET /api/v1/orders`, `GET /api/v1/orders/{id}`.
  - Domain validation: CMT/FOB check, at least one active size entry, and individual size quantities (`quantity >= 1`).

#### Milestone 3 WBS Continuation — Remaining Work Only

These new task IDs formalize work that remains after the original 3.2.x breakdown. They do not assign IDs to, or change the status of, completed implementation already listed above. Tasks are sequential; each stays `PENDING` until its acceptance criteria and required tests are satisfied.

| Task | Status | Scope and acceptance criteria | Required tests |
| ---- | ------ | ----------------------------- | -------------- |
| **3.3.1 — StoreOrderRequest validation** | `COMPLETED` | Add the Form Request for the approved `POST /api/v1/orders` contract. Enforce exactly one of `customer_id` or inline `customer`; required inline name, phone, and origin address; CMT/FOB; at least one size; positive integer `size_id` values and unique size IDs; quantity >= 1; optional image count/type/size limits; and rejection of client `order_number`/`status`. Enforce ADMIN authorization. The FormRequest does not check database existence or active-size status. | Focused request-rule and authorization tests: 18 passed. No route or endpoint behavior is claimed by this task. |
| **3.3.2 — OrderIntakeService core persistence** | `COMPLETED` | Implemented application orchestration using existing `Customer`, `Order`, `Size`, and explicit `OrderSize` models. Resolves/creates customer; validates required existing-customer fields without mutation; returns 404 for missing customer/size references and 422 for inactive sizes; rejects partial size resolution; snapshots customer data; generates `ORD-{ULID}` with up to three collision attempts (409 on exhaustion); explicitly sets `INTAKE`; and persists Order plus OrderSize records atomically with rollback on failure. | `OrderIntakeServiceTest` covers 12 scenarios, including collision retry success and exhaustion. SQLite: 80 passed, 308 assertions, 0 failures. PostgreSQL: 87 passed, 343 assertions, 0 errors, 0 failures. |
| **3.3.3 — Order Image Upload Lifecycle** | `PENDING` | Implement the approved upload-intent flow using the existing intent model, enum, transition service, and PostgreSQL schema. Persist one intent before each B2 upload; use private B2 storage and environment credentials; record object key/version ID; use expiring leases and safe expired-lease recovery; never expose raw keys. Select and document lease duration/renewal and scheduler cadence before worker implementation. | Tests with a storage fake for intent-before-upload ordering, successful upload metadata, partial/failing upload recovery, lease ownership/expiry, and no raw key in API-facing data or logs. |
| **3.3.4 — Order attachment and upload compensation** | `PENDING` | Coordinate order, size, image metadata persistence and `ATTACHED` intent transitions in one database transaction. If persistence fails after upload, attempt immediate compensation and persist cleanup state; attachment and cleanup claims must be mutually exclusive under concurrent execution. | Tests for atomic attachment, failure compensation, transaction rollback, competing attachment/cleanup claims, and crash/retry behavior around upload completion and database state changes. |
| **3.3.5 — Cleanup worker and scheduler** | `PENDING` | Implement durable cleanup retries and escalation for unattached objects. Follow the approved retry schedule (1m, 5m, 15m, 1h, 6h, then daily), escalation after five failures or 24h, ADMIN ownership with OWNER fallback, and daily retries in `NEEDS_ATTENTION`. Make deletion idempotent and version-aware; retain images for order lifetime. | PostgreSQL-backed tests for due-row claiming, lease expiry/recovery, retry timing/attempt tracking, escalation, cleanup idempotency when B2 object is already missing, B2 version deletion, and worker crash/signal handling. |
| **3.3.6 — POST /api/v1/orders endpoint** | `PENDING` | Add the API route and focused controller/resource composition for the approved POST contract. Require authentication and ADMIN authorization; return `201` with the `data` envelope and documented validation/error envelopes; do not alter existing Auth responses. | HTTP feature tests for success with existing and inline customers, sizes and optional images; 401/403; 404 references; 422 validation cases; persistence/storage failure compensation; and response shape/key secrecy. |
| **3.3.7 — GET order contracts** | `PENDING` | Finalize detailed `GET /api/v1/orders` and `GET /api/v1/orders/{id}` contracts in `API_CONTRACTS.md` before implementing them. Resolve response fields, authorization, pagination, filtering/sorting, missing-resource behavior, and image metadata representation using existing decisions; do not expose B2 keys. | Contract review against `BUSINESS_RULES.md`, `USER_ROLES.md`, and `ERROR_HANDLING.md`; no endpoint tests until the contracts are approved. |
| **3.3.8 — GET order endpoints** | `PENDING` | Implement the approved list and detail contracts using the existing Order relationships and response conventions. Keep query behavior and authorization within the finalized contracts. | Feature tests for authorized list/detail responses, authorization boundaries, not-found behavior, documented pagination/filter behavior, and ensuring raw object keys are absent. |
| **3.3.9 — Customer API contract finalization** | `PENDING` | Review the planned customer inventory (`POST`, `GET` collection, `GET` detail, `PATCH`) and finalize detailed contracts for endpoints required by Milestone 3 before implementation. Do not infer customer archival, deletion, or incomplete-record behavior beyond confirmed rules. | Contract review against business rules, role permissions, and error conventions; no endpoint tests until contracts are approved. |
| **3.3.10 — Required Customer API endpoints** | `PENDING` | Implement only the customer endpoints required by the approved Milestone 3 workflow, following the finalized contracts and preserving order customer snapshots. | Feature tests for each approved endpoint, validation, authorization, and customer/order snapshot preservation. |
| **3.3.11 — Schema documentation synchronization** | `PENDING` | Synchronize `DATABASE_DESIGN.md`, `DATA_DICTIONARY.md`, and the ERD with the implemented migrations, including snapshot columns, `lease_token`, `object_version_id`, constraints, and relationships. Keep schema implementation status distinct from Neon application status. | Documentation consistency review against migrations and existing model relationships; verify no unresolved decision is presented as confirmed. |

---

### Milestone 4: Pre-Production & Commercial Gating (Sampling & LoA) (Sprint 4 – 5)
- **Status**: `PENDING`
- **Scope**:
  - Sampling tracking (4-day internal reference vs 7-day customer target).
  - Sample / Look Approval state machine (`PENDING`, `REVISION`, `APPROVED`, `REJECTED`).
  - LoA commercial gate administration and payment recording.
  - Payment correction workflow with Owner approval.

---

### Milestone 5: Production Readiness, Layout & PPIC Preparation (Sprint 6)
- **Status**: `PENDING`
- **Scope**:
  - Production Readiness checklist evaluation.
  - Waiting / On Hold subsystem with mandatory recorded reasons.
  - Functional Production Layout work area mapping (Cutting, Sewing, Overlock, Embroidery, Finishing).

---

### Milestone 6: Mass Production, Progress Monitoring & QC Loop (Sprint 7 – 8)
- **Status**: `PENDING`
- **Scope**:
  - Mass production stages: Cutting → Sewing → QC → Finishing.
  - PPIC percentage progress updates (Cutting, Sewing, Finishing).
  - Corrected QC inspection cycle: `PASS → FINISHING`, `FAIL → REWORK → QC AGAIN`.
  - Production Issue Reports (isolated staff submission, PPIC management with resolution notes).
  - Delay Reports and pre-cutting Order Change Requests.

---

### Milestone 7: Fulfillment, Completion & Audit Logging (Sprint 9)
- **Status**: `PENDING`
- **Scope**:
  - Packing and Delivery / Customer Pickup tracking.
  - Authorized order completion gate (confirmation authority: `UNDECIDED`).
  - Order status audit trail logging.

---

### Milestone 8: Security Hardening, Observability & Verification (Sprint 10)
- **Status**: `PENDING`
- **Scope**:
  - Rate limiting, CORS configuration, sensitive data protection.
  - Code style with Laravel Pint and static analysis with PHPStan.
  - Full automated regression test suite.

---

### Milestone 9: Frontend Web Client Integration (Sprint 11 – 12)
- **Status**: `PENDING`
- **Scope**:
  - React + Vite + TypeScript application in `apps/web/`.
  - Typed API client consuming Laravel ERP Core `/api/v1`.
  - Role-based views (Owner, Admin, PPIC, Staff).

---

### Milestone 10: Production Deployment & Operational Verification (Sprint 13)
- **Status**: `PENDING`
- **Scope**:
  - Production deployment configuration, environment variables, incident simulations.
