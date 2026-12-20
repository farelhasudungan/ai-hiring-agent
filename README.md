Dev VPS setup and GitHub Actions CI/CD: [deployment guide](docs/dev-vps.md).

# Roku, an AI hiring agent

Roku is a Laravel application for recruiters. You import candidates for a job
posting, let an AI score them against the job requirements, and record the
hiring decision yourself. The AI recommends. Only a recruiter shortlists,
interviews, hires, or rejects.

## Features

- Sign up, create a company, and manage job postings with required skills,
  optional skills, and minimum experience.
- Import candidates from PDF files, ZIP files of PDFs, or a CSV export of a
  Google Sheet. Google Drive file links in the sheet are downloaded in the
  background. Duplicate documents are skipped.
- Parse PDFs to text in a queued job.
- Run AI screening for selected candidates or for every waiting candidate. Each
  screening stores a 0 to 100 score, a recommendation, matched and missing
  skills, risk flags, and a Markdown summary.
- Configure Senopati, Claude, OpenAI, Gemini, or OpenRouter per company at
  `/settings/ai`. When one provider fails, the next configured provider answers.
- Ask the AI chat (**Find candidates**) about candidates. The AI searches, counts, and reads candidates
  through tools and shows the matching candidates as cards.
- Record a decision (Shortlisted, Interview, Hired, or Rejected) with notes on
  the candidate detail page. Each status change is written to `activity_logs`.

## Stack

- PHP 8.3 or later, Laravel 13
- Blade, Tailwind CSS 4, Vite 8
- SQLite for local development and tests. PostgreSQL 16 on the dev VPS.
- Database queue (`QUEUE_CONNECTION=database`, table `queue_jobs`)
- `smalot/pdfparser` for PDF text. Local disk or Cloudflare R2 for uploads.
- Pest 5 for tests, Pint for formatting

## Local setup

You need PHP 8.3 or later with the SQLite extension, Composer, and Node.js with npm.

1. Install dependencies, create `.env`, generate the app key, run the
   migrations, and build the frontend:

	```bash
	composer run setup
	```

2. Optional: seed a demo company with the user `test@example.com` and the
   password `password`:

	```bash
	php artisan db:seed
	```

3. Start the web server, the queue listener, the log viewer, and Vite:

	```bash
	composer run dev
	```

4. Set `AI_DEFAULT_API_KEY` in `.env` to give every company the default AI
   provider (Senopati with `qwen3:14b`). Without it, add an AI provider and API
   key under **AI settings** before you run a screening or use the chat.

5. Open `http://localhost:8000` and log in.

PDF parsing, Drive downloads, and AI screening run as queued jobs.
`composer run dev` starts a queue listener. If you start the server another way,
also run `php artisan queue:work`. Without a worker, imported candidates stay in
`parsing` and screenings stay in `analyzing`.

To store uploaded documents in Cloudflare R2, set `INTAKE_DISK=r2` and the
`R2_*` variables in `.env`.

## Tests

```bash
php artisan test --compact
```

`composer run test` clears the config cache first and then runs the same suite.
Tests use in-memory SQLite and the `sync` queue, so they need no worker.

## Documentation

- [Architecture](docs/architecture.md): layers, folder structure, and the candidate workflow
- [Database schema](docs/database-schema.md): tables, status lifecycle, and migrations
- [Progress](docs/task.md): done and missing features, in Indonesian
- [Dev VPS deployment](docs/dev-vps.md): server setup and CI/CD
