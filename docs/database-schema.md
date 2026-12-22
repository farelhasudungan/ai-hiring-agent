# Database Schema

This document describes the application's database schema, its relationships,
and the conventions used by the migrations and Eloquent models.

- **Database:** PostgreSQL 16 on the dev VPS. `.env.example` uses SQLite, and the
  tests use in-memory SQLite.
- **Source of truth:** migrations in `database/migrations/`
- **Last verified:** 2026-12-07
- **Architecture context:** [architecture.md](architecture.md)

## Contents

- [1. Conventions](#1-conventions)
  - [1.1 Table map](#11-table-map)
- [2. Entity relationship diagram](#2-entity-relationship-diagram)
- [3. Table reference](#3-table-reference)
  - [3.1 Tenancy and identity](#31-tenancy-and-identity)
  - [3.2 Jobs and applications](#32-jobs-and-applications)
  - [3.3 Documents and AI](#33-documents-and-ai)
  - [3.4 AI settings and chat](#34-ai-settings-and-chat)
  - [3.5 Audit and settings](#35-audit-and-settings)
  - [3.6 Framework tables](#36-framework-tables)
- [4. Status and type values](#4-status-and-type-values)
- [5. Application status lifecycle](#5-application-status-lifecycle)
- [6. Delete behavior](#6-delete-behavior)
- [7. Model map](#7-model-map)
- [8. Data flows](#8-data-flows)
- [9. Operational notes](#9-operational-notes)
- [10. Migrations and seeding](#10-migrations-and-seeding)
- [11. Known limitations](#11-known-limitations)

## 1. Conventions

- Primary keys are auto-incrementing `bigint` columns named `id`.
- Foreign keys use the `{model}_id` convention, except `applications.job_id`,
  `ai_screenings.job_id`, `chat_conversations.job_id`, and
  `chat_messages.conversation_id`.
- Tenant-owned top-level records carry `company_id`.
- `created_at` and `updated_at` are nullable timestamps unless noted.
- JSON data is stored in `json` columns and cast to arrays by models.
- Status, type, plan, source, and role values are strings. They are **not**
  database enums. Application code enforces the allowed values, which are
  listed in [section 4](#4-status-and-type-values).
- The database does not enforce company scoping. Every query that reads or
  writes tenant data must apply `company_id` scoping explicitly.
- The recruitment vacancy table is `job_postings`, not `jobs`. Laravel's
  database queue uses `queue_jobs`, configured through `DB_QUEUE_TABLE`.
- There are no soft-delete columns. Foreign key actions control deletion. See
  [section 6](#6-delete-behavior).

### 1.1 Table map

| Table | Domain | Purpose |
| --- | --- | --- |
| `companies` | Tenancy | Company (tenant) record |
| `users` | Tenancy | Admin, HR, interviewer, and viewer accounts |
| `job_postings` | Jobs | Recruitment vacancies and requirements |
| `applications` | Jobs | One candidate for one job, with the candidate's contact details |
| `application_documents` | Documents and AI | Uploaded PDFs, sheet rows, Drive links, and parsed text |
| `ai_screenings` | Documents and AI | AI scores, recommendations, and screening history |
| `ai_provider_settings` | AI settings | AI providers a company configured, in fallback order |
| `chat_conversations` | Chat | A user's AI chat about candidates |
| `chat_messages` | Chat | Questions and answers in a conversation |
| `activity_logs` | Audit | Append-only activity history |
| `settings` | Settings | Global key and value pairs. No code reads or writes it. |
| `password_reset_tokens` | Framework | Password reset tokens |
| `sessions` | Framework | Database-backed sessions |
| `cache` | Framework | Database cache store |
| `cache_locks` | Framework | Atomic cache locks |
| `queue_jobs` | Framework | Database queue |
| `job_batches` | Framework | Batched queue jobs |
| `failed_jobs` | Framework | Failed queue jobs |

The forms tables, `candidates`, and `email_messages` existed in earlier
migrations and were dropped. See [section 10](#10-migrations-and-seeding).

## 2. Entity relationship diagram

```mermaid
erDiagram
    COMPANIES ||--o{ USERS : "has"
    COMPANIES ||--o{ JOB_POSTINGS : "owns"
    COMPANIES ||--o{ APPLICATIONS : "owns"
    COMPANIES ||--o{ AI_PROVIDER_SETTINGS : "configures"
    COMPANIES ||--o{ CHAT_CONVERSATIONS : "owns"

    USERS |o--o{ APPLICATIONS : "reviews"
    USERS ||--o{ CHAT_CONVERSATIONS : "starts"
    USERS |o--o{ ACTIVITY_LOGS : "performs"

    JOB_POSTINGS ||--o{ APPLICATIONS : "receives"
    JOB_POSTINGS ||--o{ AI_SCREENINGS : "evaluates"
    JOB_POSTINGS |o--o{ CHAT_CONVERSATIONS : "scopes"

    APPLICATIONS ||--o{ APPLICATION_DOCUMENTS : "has"
    APPLICATIONS ||--o{ AI_SCREENINGS : "has"
    APPLICATIONS |o--o{ ACTIVITY_LOGS : "logs"

    AI_SCREENINGS }o--o| APPLICATION_DOCUMENTS : "reads"

    CHAT_CONVERSATIONS ||--o{ CHAT_MESSAGES : "contains"
```

## 3. Table reference

### 3.1 Tenancy and identity

#### `companies`

**Model:** `App\Models\Company`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `name` | varchar(255) | no | — | Company display name |
| `slug` | varchar(255) | no | — | Unique. `AuthService` appends a UUID to the slugged name. |
| `plan` | varchar(255) | no | `free` | `free`, `pro`, `enterprise` |
| `default_ai_position` | integer | no | `0` | Position of the server-managed default AI provider in the company's provider order |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** unique `slug`.

**Relationships:** `users()`, `jobPostings()`, `applications()`,
`aiProviderSettings()` (ordered by `position`, then `id`).

#### `users`

**Model:** `App\Models\User`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `name` | varchar(255) | no | — | |
| `email` | varchar(255) | no | — | Unique login email |
| `email_verified_at` | timestamp | yes | — | |
| `password` | varchar(255) | no | — | Hashed password |
| `remember_token` | varchar(100) | yes | — | |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |
| `company_id` | bigint | yes | — | FK to `companies.id`, `RESTRICT` |
| `role` | varchar(255) | no | `viewer` | `admin`, `hr`, `interviewer`, `viewer` |

**Indexes and constraints:** unique `email`, index on `company_id`.

**Relationships:** `company()`, `reviewedApplications()` through
`applications.reviewed_by`, `activityLogs()`.

> A new user has no company and the `viewer` role. Creating a company sets
> `company_id` and changes the role to `admin`. Only `admin` and `hr` users can
> change job postings, run intake and screening, record decisions, configure AI,
> and use the chat.

### 3.2 Jobs and applications

#### `job_postings`

**Model:** `App\Models\JobPosting`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `company_id` | bigint | no | — | FK to `companies.id`, `RESTRICT` |
| `title` | varchar(255) | no | — | |
| `department` | varchar(255) | yes | — | |
| `location` | varchar(255) | yes | — | |
| `status` | varchar(255) | no | `draft` | `draft`, `open`, `closed` |
| `description` | text | no | — | |
| `requirements` | text | yes | — | |
| `required_skills` | json | no | — | Array of required skill names |
| `nice_to_have` | json | yes | — | Array of optional skill names |
| `min_experience_years` | integer | yes | — | |
| `google_form_token_hash` | varchar(64) | yes | — | Unique SHA-256 hash of the Google Form webhook bearer token |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** index on `company_id`, index on
`(company_id, status)`.

**Relationships:** `company()`, `applications()`, `aiScreenings()`.
`screenableApplications()` returns the applications that AI screening may pick.

#### `applications`

**Model:** `App\Models\Application`

An application holds the candidate's details directly. There is no separate
candidate table.

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `company_id` | bigint | no | — | FK to `companies.id`, `RESTRICT` |
| `job_id` | bigint | no | — | FK to `job_postings.id`, `RESTRICT` |
| `full_name` | varchar(255) | yes | — | From the sheet row, or filled by AI screening when empty |
| `email` | varchar(255) | yes | — | Indexed. Filled the same way as `full_name`. |
| `phone` | varchar(255) | yes | — | Filled by AI screening when empty |
| `linkedin_url` | varchar(255) | yes | — | No code writes it yet |
| `portfolio_url` | varchar(255) | yes | — | No code writes it yet |
| `source` | varchar(255) | no | `manual` | `pdf`, `sheet`, or `google_form` from intake |
| `status` | varchar(255) | no | `received` | See [section 5](#5-application-status-lifecycle) |
| `latest_match_score` | integer | yes | — | Copy of the latest successful score |
| `latest_ai_status` | varchar(255) | yes | — | `queued`, `running`, `success`, `failed` |
| `latest_ai_at` | timestamp | yes | — | When the latest successful screening finished |
| `submitted_at` | timestamp | no | — | Import time |
| `reviewed_at` | timestamp | yes | — | Set by a recruiter decision |
| `reviewed_by` | bigint | yes | — | FK to `users.id`, `SET NULL`. Set by a recruiter decision. |
| `notes` | text | yes | — | Recruiter notes from the decision form |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** indexes on `company_id`, `job_id`, `reviewed_by`,
`email`, `submitted_at`, and `(company_id, status)`.

**Relationships:** `company()`, `job()`, `reviewer()`, `documents()`,
`aiScreenings()`, `activityLogs()`.

> `latest_match_score`, `latest_ai_status`, and `latest_ai_at` are a cache for
> list views. The screening history is in `ai_screenings`.
>
> The database does not prevent duplicate applications. `IntakeService` skips a
> candidate when an application for the same job already has a document with
> the same `content_hash`.

### 3.3 Documents and AI

#### `application_documents`

**Model:** `App\Models\ApplicationDocument`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `application_id` | bigint | no | — | FK to `applications.id`, `RESTRICT` |
| `type` | varchar(255) | no | — | `resume`, `cover_letter`, `portfolio`, `sheet_row`, `form_response`, `other` |
| `file_name` | varchar(255) | no | — | Upload name, sheet row label, or sheet column header |
| `origin_name` | varchar(255) | yes | — | Entry name inside a ZIP, or the downloaded Drive file name |
| `file_path` | varchar(255) | yes | — | Path on the intake disk. Null until a Drive link is downloaded. |
| `source_url` | varchar(2048) | yes | — | Google Drive link the file is downloaded from |
| `mime_type` | varchar(255) | yes | — | |
| `size_bytes` | bigint | yes | — | |
| `content_hash` | varchar(64) | yes | — | SHA-256 of the content, used to detect duplicates |
| `parsing_status` | varchar(255) | no | `pending` | `pending`, `success`, `failed` |
| `parsed_text` | text | yes | — | Extracted text for AI input and chat search |
| `error_message` | text | yes | — | Parsing or download failure reason |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** index on `application_id`, index on `content_hash`.
On PostgreSQL only, the GIN index `application_documents_parsed_text_fts` covers
`to_tsvector('simple', parsed_text)`. The chat search uses it.

**Relationships:** `application()`, `aiScreenings()`.

> The intake disk is `config('filesystems.intake_disk')`, set by `INTAKE_DISK`
> (`local` or `r2`). A `sheet_row` document stores the row as `Header: value`
> lines and is parsed at import time.

#### `ai_screenings`

**Model:** `App\Models\AiScreening`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `application_id` | bigint | no | — | FK to `applications.id`, `RESTRICT` |
| `job_id` | bigint | no | — | FK to `job_postings.id`, `RESTRICT` |
| `document_id` | bigint | yes | — | Primary document, FK `SET NULL`. The resume when there is one. |
| `model_name` | varchar(255) | no | — | Model that answered |
| `status` | varchar(255) | no | `queued` | `running`, `success`, `failed` |
| `prompt_text` | text | no | — | User prompt sent to the model |
| `raw_response` | text | yes | — | Raw model reply |
| `parsed_response` | json | yes | — | Parsed reply |
| `match_score` | integer | yes | — | `0` to `100` |
| `recommendation` | varchar(255) | yes | — | `strong_match`, `shortlist`, `review`, `reject` |
| `summary_path` | varchar(255) | yes | — | Markdown reply on the `local` disk, `ai-screenings/{application_id}/{id}.md` |
| `candidate_skills` | json | yes | — | Every skill the model found in the documents |
| `matched_skills` | json | yes | — | Required skills the candidate has |
| `missing_skills` | json | yes | — | Required skills the candidate lacks |
| `experience_years` | integer | yes | — | Total years of experience, `0` to `60`, from the model |
| `education_level` | varchar(255) | yes | — | Highest completed: `high_school`, `diploma`, `bachelor`, `master`, `doctorate` |
| `risk_flags` | json | yes | — | Concerns the model found |
| `pipeline_trace` | json | yes | — | Real-time 3-stage multi-agent execution trace and optional reasoning |
| `input_snapshot` | json | yes | — | Not written by the screening service. The seeder fills it. |
| `error_message` | text | yes | — | Failure reason |
| `started_at` | timestamp | yes | — | |
| `completed_at` | timestamp | yes | — | |
| `duration_ms` | integer | yes | — | |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** indexes on `application_id`, `job_id`,
`document_id`, and `(application_id, status)`.

**Relationships:** `application()`, `job()`, `document()`.

> `CandidateScreeningService` sends the text of every parsed document, joined
> by `Application::combinedDocumentText()`. `document_id` records only the
> primary one.

### 3.4 AI settings and chat

#### `ai_provider_settings`

**Model:** `App\Models\AiProviderSetting`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `company_id` | bigint | no | — | FK to `companies.id`, `RESTRICT` |
| `provider` | varchar(255) | no | — | `senopati`, `openai`, `openrouter`, `claude`, `gemini` |
| `model` | varchar(255) | no | — | Model id sent to the provider |
| `api_key` | text | no | — | Encrypted with the application key, hidden from serialization |
| `position` | integer | no | `0` | Company-chosen priority order for failover |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** index on `company_id`.

> A company can have several settings. `AiService` tries them in `position`
> (then `id`) order and moves to the next one when a provider fails. The chat
> can put one setting first. The provider list comes from `config/ai.php`. The
> server-managed default provider comes from `SENOPATI_API_KEY` (or
> `AI_DEFAULT_*` in `config/ai.php`) and is never stored in this table. Its
> order relative to custom providers is stored in
> `companies.default_ai_position`. When a company puts its own provider first,
> automatic failover never falls back to the server default so candidate data
> is not sent there unasked; users can still pick it explicitly in the chat.

#### `chat_conversations`

**Model:** `App\Models\ChatConversation`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `company_id` | bigint | no | — | FK to `companies.id`, `CASCADE` |
| `user_id` | bigint | no | — | FK to `users.id`, `CASCADE` |
| `job_id` | bigint | yes | — | FK to `job_postings.id`, `SET NULL`. When set, the chat only searches this job's candidates. |
| `title` | varchar(255) | no | — | |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** index on `(user_id, updated_at)`.

**Relationships:** `company()`, `user()`, `job()`, `messages()`.

#### `chat_messages`

**Model:** `App\Models\ChatMessage`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `conversation_id` | bigint | no | — | FK to `chat_conversations.id`, `CASCADE` |
| `role` | varchar(255) | no | — | `user`, `assistant` |
| `content` | text | no | — | |
| `tool_calls` | json | yes | — | Tool calls the AI made for this answer |
| `candidate_ids` | json | yes | — | Application ids shown as cards with the answer |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

**Indexes and constraints:** index on `(conversation_id, id)`.

**Relationships:** `conversation()`.

### 3.5 Audit and settings

#### `activity_logs`

**Model:** `App\Models\ActivityLog`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `user_id` | bigint | yes | — | FK to `users.id`, `SET NULL` |
| `application_id` | bigint | yes | — | FK to `applications.id`, `SET NULL` |
| `action` | varchar(255) | no | — | `created`, `status_changed` |
| `description` | text | yes | — | |
| `meta` | json | yes | — | `{origin}` for `created`, `{from, to}` for `status_changed` |
| `created_at` | timestamp | no | `CURRENT_TIMESTAMP` | Append-only |

**Indexes and constraints:** indexes on `user_id` and `application_id`.

**Relationships:** `user()`, `application()`.

> Two places write rows. `IntakeService` writes `created` for each imported
> application. `Application::recordDecision()` writes `status_changed` when a
> decision changes the status. There is no `updated_at` column, and the model
> sets `UPDATED_AT = null`.

#### `settings`

**Model:** `App\Models\Setting`

| Column | Type | Null | Default | Notes |
| --- | --- | --- | --- | --- |
| `id` | bigint | no | auto | Primary key |
| `key` | varchar(255) | no | — | Unique setting key |
| `value` | json | yes | — | Setting value |
| `created_at` | timestamp | yes | — | |
| `updated_at` | timestamp | yes | — | |

> The table is global and no application code uses it. AI configuration is in
> `ai_provider_settings`.

### 3.6 Framework tables

Laravel's default migrations create these tables.

| Table | Key columns | Purpose |
| --- | --- | --- |
| `password_reset_tokens` | `email` (PK), `token`, `created_at` | Password reset tokens |
| `sessions` | `id` (PK), `user_id`, `ip_address`, `user_agent`, `payload`, `last_activity` | Database sessions |
| `cache` | `key` (PK), `value`, `expiration` | Database cache store |
| `cache_locks` | `key` (PK), `owner`, `expiration` | Atomic cache locks |
| `queue_jobs` | `id`, `queue`, `payload`, `attempts`, `reserved_at`, `available_at`, `created_at` | Database queue |
| `job_batches` | `id` (PK), `name`, `total_jobs`, `pending_jobs`, `failed_jobs`, `failed_job_ids`, `options`, `cancelled_at`, `created_at`, `finished_at` | Batched jobs |
| `failed_jobs` | `id`, `uuid` (unique), `connection`, `queue`, `payload`, `exception`, `failed_at` | Failed queue jobs |

> `sessions.user_id` is indexed but has no foreign key constraint. This matches
> Laravel's default session migration.

## 4. Status and type values

Application code enforces these string values. They are not database enums.

| Table.column | Allowed values |
| --- | --- |
| `companies.plan` | `free`, `pro`, `enterprise` |
| `users.role` | `admin`, `hr`, `interviewer`, `viewer` |
| `job_postings.status` | `draft`, `open`, `closed` |
| `applications.source` | `pdf`, `sheet`. The column default is `manual`. |
| `applications.status` | `received`, `parsing`, `queued`, `analyzing`, `scored`, `failed`, `shortlisted`, `interview`, `hired`, `rejected`, `archived` |
| `applications.latest_ai_status` | `queued`, `running`, `success`, `failed` |
| `application_documents.type` | `resume`, `cover_letter`, `portfolio`, `sheet_row`, `other` |
| `application_documents.parsing_status` | `pending`, `success`, `failed` |
| `ai_screenings.status` | `running`, `success`, `failed`. The column default is `queued`. |
| `ai_screenings.recommendation` | `strong_match`, `shortlist`, `review`, `reject` |
| `ai_provider_settings.provider` | `openai`, `openrouter`, `claude`, `gemini` |
| `chat_messages.role` | `user`, `assistant` |
| `activity_logs.action` | `created`, `status_changed` |

No code sets `archived`.

## 5. Application status lifecycle

Three owners change `applications.status`. Intake owns the status until the
documents are parsed. AI screening owns it while a screening runs. After that,
only a recruiter decision changes it.

```mermaid
stateDiagram-v2
    [*] --> parsing: import with a pending document
    [*] --> queued: import with only parsed documents
    failed --> parsing: download retried
    parsing --> queued: at least one document parsed
    parsing --> failed: no document parsed

    received --> analyzing: screening started
    queued --> analyzing: screening started
    failed --> analyzing: screening started
    scored --> analyzing: screening started again
    analyzing --> scored: AI reply parsed
    analyzing --> failed: all 3 tries failed

    scored --> Decided: recruiter decision
    queued --> Decided: recruiter decision
    received --> Decided: recruiter decision
    failed --> Decided: recruiter decision
    Decided --> Decided: recruiter changes the decision

    state Decided {
        shortlisted
        interview
        hired
        rejected
    }
```

### Intake

Intake statuses are `received`, `parsing`, `queued`, and `failed`
(`Application::INTAKE_STATUSES`).

- `IntakeService` creates an application as `parsing` when a document still
  needs a download or a parse. It creates the application as `queued` when every
  document already has text, for example a sheet row without Drive links.
- `received` is the column default. Intake does not write it.
- `ParseApplicationDocument` and `DownloadLinkedDocument` call
  `Application::refreshIntakeStatus()` when they finish. That method sets
  `parsing` while any document is `pending`, `queued` when at least one document
  is `success`, and `failed` otherwise.
- `refreshIntakeStatus()` changes nothing when the current status is not an
  intake status. A screened or decided application keeps its status.
- Importing the same sheet again queues another download for links that failed.
  That moves a `failed` application back to `parsing`.

### Screening

- `ScreeningController` sets the application to `analyzing` with
  `latest_ai_status = queued`, then dispatches `ScreenApplication`.
- Without a selection, it picks applications in `received`, `queued`, or `failed`
  (`Application::SCREENABLE_STATUSES`). With a selection, it also accepts
  `scored` (`Application::SELECTABLE_STATUSES`). Both cases need at least one
  document with `parsing_status = success`.
- `CandidateScreeningService` sets `scored` when the reply parses.
  `ScreenApplication` tries 3 times and then sets `failed`. When the company has
  no AI provider, it sets `failed` without a retry.

### Recruiter decision

- A recruiter can decide from `received`, `queued`, `failed`, `scored`,
  `shortlisted`, `interview`, `hired`, or `rejected`
  (`Application::DECIDABLE_STATUSES`). The new status is `shortlisted`,
  `interview`, `hired`, or `rejected` (`Application::DECISIONS`).
- `Application::recordDecision()` refuses while the status is `parsing` or
  `analyzing`, and the page shows an error.
- A decision sets `status`, `reviewed_at`, `reviewed_by`, and `notes`. When the
  status changes, it writes an `activity_logs` row with action `status_changed`
  and meta `{"from": "<old status>", "to": "<new status>"}`.
- Saving the same decision again updates `reviewed_at`, `reviewed_by`, and
  `notes`, and writes no log row.
- A decided application is not in `SCREENABLE_STATUSES`,
  `SELECTABLE_STATUSES`, or `INTAKE_STATUSES`. Bulk screening and intake skip it.

## 6. Delete behavior

| Relationship | On delete | Effect |
| --- | --- | --- |
| `users.company_id` to `companies` | `RESTRICT` | A company with users cannot be deleted |
| `job_postings.company_id` to `companies` | `RESTRICT` | A company with jobs cannot be deleted |
| `applications.company_id` to `companies` | `RESTRICT` | A company with applications cannot be deleted |
| `ai_provider_settings.company_id` to `companies` | `RESTRICT` | A company with AI settings cannot be deleted |
| `chat_conversations.company_id` to `companies` | `CASCADE` | Conversations go with the company |
| `chat_conversations.user_id` to `users` | `CASCADE` | Conversations go with the user |
| `chat_conversations.job_id` to `job_postings` | `SET NULL` | The conversation stays and searches all jobs |
| `chat_messages.conversation_id` to `chat_conversations` | `CASCADE` | Messages go with the conversation |
| `applications.job_id` to `job_postings` | `RESTRICT` | A job with applications cannot be deleted |
| `applications.reviewed_by` to `users` | `SET NULL` | The application stays if the reviewer is deleted |
| `application_documents.application_id` to `applications` | `RESTRICT` | Preserve documents |
| `ai_screenings.application_id` to `applications` | `RESTRICT` | Preserve screening history |
| `ai_screenings.job_id` to `job_postings` | `RESTRICT` | Preserve screening history |
| `ai_screenings.document_id` to `application_documents` | `SET NULL` | The screening stays if the document is removed |
| `activity_logs.user_id` to `users` | `SET NULL` | Keep audit history |
| `activity_logs.application_id` to `applications` | `SET NULL` | Keep audit history |

## 7. Model map

| Model | Table | Main relationships |
| --- | --- | --- |
| `Company` | `companies` | users, job postings, applications, AI provider settings |
| `User` | `users` | company, reviewed applications, activity logs |
| `JobPosting` | `job_postings` | company, applications, AI screenings |
| `Application` | `applications` | company, job, reviewer, documents, AI screenings, activity logs |
| `ApplicationDocument` | `application_documents` | application, AI screenings |
| `AiScreening` | `ai_screenings` | application, job, document |
| `AiProviderSetting` | `ai_provider_settings` | company |
| `ChatConversation` | `chat_conversations` | company, user, job, messages |
| `ChatMessage` | `chat_messages` | conversation |
| `ActivityLog` | `activity_logs` | user, application |
| `Setting` | `settings` | — |

## 8. Data flows

```text
Recruiter imports candidates for a job posting
  ├── PDF or ZIP upload: one application per PDF, document type resume
  └── CSV upload: one application per row
        ├── sheet_row document with the row text, already parsed
        └── one document per Google Drive link, file_path null, source_url set

Queued jobs
  ├── DownloadLinkedDocument: Drive link to PDF on the intake disk
  ├── ParseApplicationDocument: PDF to parsed_text
  └── Application::refreshIntakeStatus()

Recruiter starts AI screening
  ├── ScreeningController: status analyzing, dispatch ScreenApplication
  └── CandidateScreeningService
        ├── writes ai_screenings (prompt, reply, score, recommendation, skills)
        ├── stores the reply as Markdown at summary_path
        └── updates applications.status and latest_match_score, latest_ai_status, latest_ai_at

Recruiter records a decision
  └── Application::recordDecision()
        ├── applications.status, reviewed_at, reviewed_by, notes
        └── activity_logs status_changed {from, to}

Recruiter asks the AI chat
  ├── chat_conversations, optionally scoped to one job_id
  └── chat_messages with tool_calls and candidate_ids
```

## 9. Operational notes

- **Company scoping:** policies and queries enforce it. Child tables such as
  `application_documents`, `ai_screenings`, `chat_messages`, and `activity_logs`
  do not carry `company_id`. Scope them through their parent records.
- **JSON columns:** the migrations use `json`. If you need indexed JSON
  queries on PostgreSQL, migrate the selected columns to `jsonb`.
- **Denormalized AI fields:** `applications.latest_*` is a cache for list views.
  `ai_screenings` is the source of truth.
- **Queue naming:** the queue table is `queue_jobs`, and recruitment vacancies are
  `job_postings`. Do not create a domain table named `jobs`.
- **File storage:** `file_path` values are relative to the intake disk.
  `summary_path` values are relative to the `local` disk.
- **API keys:** `ai_provider_settings.api_key` is encrypted with `APP_KEY`.
  Changing `APP_KEY` makes the stored keys unreadable.

## 10. Migrations and seeding

### Migration order

| Migration | Creates or changes |
| --- | --- |
| `0001_01_01_000000_create_users_table.php` | `users`, `password_reset_tokens`, `sessions` |
| `0001_01_01_000001_create_cache_table.php` | `cache`, `cache_locks` |
| `0001_01_01_000002_create_jobs_table.php` | `queue_jobs`, `job_batches`, `failed_jobs` |
| `2026_11_03_000001_create_hiring_schema.php` | `companies`, users columns, `job_postings`, `candidates`, `applications`, `application_documents`, `ai_screenings`, `email_messages`, `activity_logs`, `settings` |
| `2026_11_03_000002_create_form_schema.php` | forms tables and `job_postings.form_id` |
| `2026_11_03_000003_add_form_inputs_to_ai_screenings.php` | `ai_screenings.form_submission_id`, `ai_screenings.input_snapshot` |
| `2026_11_04_163511_make_company_id_nullable_on_users_table.php` | `users.company_id` nullable |
| `2026_11_05_040644_add_public_token_to_forms_table.php` | `forms.public_token` |
| `2026_11_16_023044_drop_form_feature.php` | drops the forms tables, `job_postings.form_id`, and `ai_screenings.form_submission_id` |
| `2026_11_16_040344_move_candidate_fields_to_applications.php` | copies candidate details to `applications`, drops `candidates`, `email_messages`, `applications.candidate_id`, and `activity_logs.candidate_id` |
| `2026_11_16_040830_replace_summary_with_summary_path_on_ai_screenings.php` | moves `ai_screenings.summary` to Markdown files and adds `summary_path` |
| `2026_11_16_055437_add_intake_columns_to_application_documents_table.php` | `application_documents.content_hash`, `origin_name` |
| `2026_11_16_060439_create_ai_provider_settings_table.php` | `ai_provider_settings`, one per company |
| `2026_11_16_082315_create_chat_conversations_table.php` | `chat_conversations` |
| `2026_11_16_082316_create_chat_messages_table.php` | `chat_messages`, and the PostgreSQL full-text index on `parsed_text` |
| `2026_11_16_084246_rename_filters_to_tool_calls_on_chat_messages_table.php` | `chat_messages.filters` renamed to `tool_calls` |
| `2026_11_17_033117_add_source_url_to_application_documents_table.php` | `application_documents.source_url`, nullable `file_path` |
| `2026_11_17_034646_allow_multiple_ai_provider_settings_per_company.php` | drops the unique `company_id` on `ai_provider_settings` |

### Local setup

```bash
php artisan migrate
```

For a clean development database:

```bash
php artisan migrate:fresh --seed
```

`DatabaseSeeder` creates `Demo Company`, an `admin` user `test@example.com` with
the password `password`, two open job postings, and one application with a parsed
document and a successful AI screening. It creates no AI provider setting.

## 11. Known limitations

- The database does not enforce status and type values. Add PHP enums or
  check constraints if stronger guarantees are needed.
- Skills are stored as JSON. Filtering or reporting by skill needs a normalized
  table such as `application_skills`.
- `ai_screenings.document_id` records one document. The documents sent in a run
  are not stored per run.
- `settings` is global and unused.
- There are no soft deletes. `RESTRICT` protects audit history.
  `JobPostingController::destroy` refuses to delete a job posting that has
  applications and tells the user to close it instead.
