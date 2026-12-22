# Application Architecture

## Purpose and status

This project is an AI-assisted recruitment and applicant tracking application.
Recruiters create job postings, import candidates, run AI screening against the
job requirements, and record the hiring decision. AI gives a score and a
recommendation. Only a recruiter changes a candidate to shortlisted, interview,
hired, or rejected.

These workflows exist in the code today:

- Sign up, log in, and create a company. The user who creates the company
  becomes its `admin`.
- Create, edit, and delete job postings.
- Import candidates for a job from PDF or ZIP uploads, or from a CSV export of a
  Google Sheet. Google Drive links in the sheet are downloaded in the background.
- Parse PDFs to text in a queued job.
- Start AI screening for selected candidates or for every waiting candidate.
- Configure one or more AI providers per company. Claude, OpenAI, Gemini, and
  OpenRouter are supported, and the next configured provider takes over when one
  fails.
- Ask an AI chat about candidates. The AI reads candidate data through tools.
- Record a hiring decision with notes on the candidate detail page.

The tables, the status lifecycle, and the relationships are in
[database-schema.md](database-schema.md). The public landing page is
`resources/views/welcome.blade.php`.

The application is a Laravel monolith with a lightweight service layer and
queued background jobs. Separate deployable services are not required.

## Layer responsibilities

```text
HTTP request
    |
Routing / middleware / Form Request / authorization
    |
Controller
    |
Service -----------------------> AiService (external AI APIs)
    |
Repository (only where it adds value)
    |
Eloquent model
    |
Database

Queued job --------------------> Service
```

| Layer | Responsibility | Must not own |
| --- | --- | --- |
| Form Request | Validate input structure and field constraints; authorize the request where appropriate | Database workflows or AI calls |
| Policy / authorization boundary | Check whether the actor may perform the operation | Persistence or HTTP response formatting |
| Controller | Receive validated input, invoke the operation, return a view or response | Business rules or complex queries |
| Service | Enforce business rules, coordinate operations, own transaction boundaries | HTTP request/response dependencies |
| Repository | Encapsulate meaningful queries and persistence operations | Hiring decisions, notifications, or AI calls |
| Eloquent model | Represent stored data, relationships, casts, and reusable query scopes | End-to-end workflow orchestration |
| Job | Schedule background execution, retries, and terminal failure handling | A second implementation of business rules |
| AiService | Communicate with the external AI providers | Application status transitions or database workflows |

Request validation and business validation are different. A request can contain
valid fields while the operation is invalid, for example a decision on a
candidate whose screening is still running. The code that owns the operation
must enforce these business rules when it is called from HTTP or from a job.
Non-HTTP entry points must also establish the appropriate authorization or
trusted system context. Using a service is not an authorization bypass.

### Where the code deviates

- **Status transitions live in several places.** `Application::refreshIntakeStatus()`
  derives the intake status from the documents. `Application::recordDecision()`
  applies a recruiter decision and writes the activity log. `ScreeningController`
  claims candidates by setting `analyzing`. `CandidateScreeningService` sets
  `scored`, and `ScreenApplication::failed()` sets `failed`. Both model methods
  lock the application row in a transaction.
- **One repository.** `App\Repositories\AuthRepository` is the only repository.
  Other services and controllers use Eloquent directly.
- **Intake jobs hold their own logic.** `ParseApplicationDocument` extracts the
  PDF text through `PdfTextExtractor`, and `DownloadLinkedDocument` downloads the
  Drive file. Neither job calls a service.
- **Authorization goes through the job posting.** There is no `ApplicationPolicy`.
  Candidate routes use `scopeBindings()`, so the application must belong to the
  job posting in the URL. The candidate detail page checks `JobPostingPolicy::view`.
  The intake, screening, and decision Form Requests check `JobPostingPolicy::update`,
  which only `admin` and `hr` users of the same company pass.

## Folder structure

Generated with `find app -type f -not -path '*/graphify-out/*' | sort`, then
grouped by folder.

```text
app/
├── Http/
│   ├── Controllers/
│   │   ├── AiSettingController.php      AI provider settings, model list, connection test
│   │   ├── CandidateController.php      candidate detail and hiring decision
│   │   ├── ChatController.php           chat conversations and streamed answers
│   │   ├── CompanyController.php
│   │   ├── DashboardController.php
│   │   ├── JobPostingController.php
│   │   ├── PdfIntakeController.php
│   │   ├── RegistrationController.php
│   │   ├── ScreeningController.php      claims candidates and dispatches ScreenApplication
│   │   ├── SessionController.php
│   │   └── SheetIntakeController.php
│   └── Requests/                        Form Requests for every action that takes input
├── Jobs/
│   ├── DownloadLinkedDocument.php       downloads a Google Drive PDF, then dispatches parsing
│   ├── ParseApplicationDocument.php     extracts PDF text, refreshes the intake status
│   └── ScreenApplication.php            runs CandidateScreeningService, 3 tries
├── Models/
│   ├── ActivityLog.php
│   ├── AiProviderSetting.php
│   ├── AiScreening.php
│   ├── Application.php                  status constants, refreshIntakeStatus, recordDecision
│   ├── ApplicationDocument.php
│   ├── ChatConversation.php
│   ├── ChatMessage.php
│   ├── Company.php
│   ├── JobPosting.php
│   ├── Setting.php
│   └── User.php
├── Policies/
│   ├── AiProviderSettingPolicy.php
│   ├── ChatConversationPolicy.php
│   ├── CompanyPolicy.php
│   └── JobPostingPolicy.php
├── Providers/
│   └── AppServiceProvider.php
├── Repositories/
│   └── AuthRepository.php
└── Services/
    ├── AuthService.php
    ├── Ai/
    │   ├── AiService.php                complete, stream, and chat with provider fallback
    │   ├── AiProviderManager.php        reads config/ai.php and builds provider drivers
    │   ├── AiProviderSettingService.php
    │   ├── Contracts/AiProvider.php
    │   ├── Data/                        AiResponse, AiTool, AiToolResponse, ChatTurn, ToolCall
    │   ├── Exceptions/
    │   └── Providers/                   Claude, Gemini, and OpenAi drivers extend HttpAiProvider; OpenRouter and Senopati extend OpenAi
    ├── Chat/
    │   ├── CandidateChatService.php     tool-calling loop, then a streamed answer
    │   ├── CandidateChatPromptBuilder.php
    │   ├── CandidateRetriever.php
    │   ├── CandidateSearchFilterParser.php
    │   ├── Data/CandidateSearchFilters.php
    │   └── Tools/                       SearchCandidates, CountCandidates, GetCandidateDetail, registry
    ├── Intake/
    │   ├── IntakeService.php            creates applications and documents, dispatches jobs
    │   ├── FieldCandidateBuilder.php    maps form/sheet fields into normalized candidates
    │   ├── Adapters/                    PdfIntakeAdapter (PDF and ZIP), SheetIntakeAdapter (CSV), GoogleFormIntakeAdapter (webhook)
    │   ├── Contracts/IntakeAdapter.php
    │   ├── Data/                        IntakeBatch, NormalizedCandidate, NormalizedCandidateDocument
    │   ├── DriveLink.php                parses Google Drive file links
    │   └── PdfTextExtractor.php
    └── Screening/
        ├── CandidateScreeningService.php
        ├── ScreeningPromptBuilder.php
        ├── ScreeningResultParser.php
        ├── Data/ScreeningResult.php
        └── Exceptions/

config/ai.php                            supported providers, drivers, base URLs, fallback model lists
resources/views/                         auth, chat, companies, components, job-postings, settings
routes/web.php
tests/Feature, tests/Unit
```

## Candidate workflow

1. A recruiter uploads PDFs or a ZIP to `PdfIntakeController`, a CSV to
   `SheetIntakeController`, or connects a Google Form via
   `GoogleFormConnectionController` so `GoogleFormWebhookController` imports
   responses as they arrive. The Form Request checks `JobPostingPolicy::update`
   (or verifies the posting's SHA-256 webhook token).
2. `IntakeService::ingest()` runs the adapter. It skips a candidate whose
   document hash already exists for the job. It creates one `Application`, its
   `ApplicationDocument` rows, and an `activity_logs` row with action `created`.
3. For each pending document, `IntakeService` dispatches `DownloadLinkedDocument`
   for a Drive link or `ParseApplicationDocument` for a stored file. Each job
   ends with `Application::refreshIntakeStatus()`.
4. The recruiter starts screening on the job posting page. `ScreeningController`
   sets each selected candidate to `analyzing` and dispatches `ScreenApplication`.
5. `CandidateScreeningService` builds the prompt from the job and every parsed
   document. It calls `AiService::complete()`, stores the reply as Markdown on the
   `local` disk, and saves an `ai_screenings` row. The application becomes `scored`.
6. On the candidate detail page, the recruiter records a decision. The request
   goes to `PATCH job-postings/{jobPosting}/candidates/{application}/decision`
   (`job-postings.candidates.decision`). `Application::recordDecision()` sets the
   status, `reviewed_at`, `reviewed_by`, and `notes`, and logs `status_changed`.
   It refuses while the status is `parsing` or `analyzing`.

A decided candidate keeps its status. Intake only changes the intake statuses,
and screening only picks `received`, `queued`, `failed`, or `scored` candidates.

`CandidateScreeningService` owns the screening workflow. `AiService` only talks to
the providers. The AI call runs outside any database transaction.

## Keep it simple

- Start with flat folders. Add feature subfolders only when navigation gets hard.
- Create classes when implementing a feature; do not create empty placeholders.
- No generic `BaseService` or `BaseRepository`.
- Concrete classes are fine. Add interfaces only when they provide real value.
- Do not create a repository for every model; related records can share one.
- Keep small reusable queries as model scopes instead of wrapping every Eloquent call.
- Avoid services that only forward unchanged CRUD calls.
- Use services consistently; do not add Actions, UseCases, or Managers for the same work.
- Keep company scoping and authorization explicit; extra layers do not provide security automatically.
