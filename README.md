Dev VPS setup and GitHub Actions CI/CD: [deployment guide](docs/dev-vps.md).

# Roku, an AI hiring agent

Roku is a Laravel application for recruiters. You import candidates for a job
posting, let an AI score them against the job requirements, and record the
hiring decision yourself. The AI recommends. Only a recruiter shortlists,
interviews, hires, or rejects.

## Features

- Sign up, create a company, and manage job postings with required skills,
  optional skills, and minimum experience.
- Import candidates from PDF files, ZIP files of PDFs, a CSV export of a
  Google Sheet, or live Google Form submissions via webhook. Google Drive file
  links in sheets or forms are downloaded in the background. Duplicate documents
  are skipped.
- Parse PDFs to text in a queued job.
- Run AI screening for selected candidates or for every waiting candidate. Each
  screening stores a 0 to 100 score, a recommendation, matched and missing
  skills, risk flags, and a Markdown summary.
- Configure Senopati ITS AI, Claude, OpenAI, Gemini, or OpenRouter per company
  at `/settings/ai` and reorder providers as needed. When one provider fails,
  the next active provider answers.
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

4. Set `SENOPATI_API_KEY` in `.env` to give every company the server-managed
   default AI provider (Senopati ITS AI with `qwen3:14b`). Without it, add an
   AI provider and API key under **AI settings** before you run a screening or
   use the chat.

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

## Tim Pengembang dan Pembagian Tugas (Kelompok 9)

Proyek ini dikembangkan oleh **Kelompok 9** (Departemen Teknik Informatika, Fakultas Teknologi dan Informatika Cerdas, Institut Teknologi Sepuluh Nopember) pada mata kuliah **Pemrograman Berbasis Kerangka Kerja**. Berikut adalah pembagian tugas dan kontribusi masing-masing anggota secara transparan:

| Anggota | NRP | GitHub | Peran Utama | Rincian Tugas dan Kontribusi |
| --- | --- | --- | --- | --- |
| Hamzah Ali Abdillah | 5025241023 | `@AbdillahHamzahAli` | Lead Backend, Infrastruktur AI & Pipeline Rekrutmen | Merancang arsitektur inti Laravel 13, skema database dan migrasi multi-tenant; membangun autentikasi dan manajemen perusahaan; implementasi CRUD lowongan, intake kandidat (PDF, ZIP, CSV Google Sheet, Cloudflare R2) beserta background jobs (`DownloadLinkedDocument`, `ParseApplicationDocument`); membangun `AiService` dengan multi-provider failover, layanan AI Screening, implementasi tool calling (`search_candidates`, `count_candidates`, `get_candidate_detail`), fitur keputusan HR dan `activity_logs`, serta konfigurasi CI/CD dan deployment VPS. |
| Farrel Hasudungan Immanuel Limbong | 5025241016 | `@farelhasudungan` | Agentic Chat Architecture, Streaming SSE & Dashboard | Merancang fondasi aplikasi web dan profil proyek; membangun arsitektur Agentic Chat workspace beserta mekanisme real-time SSE streaming dan sinkronisasi sesi percakapan; mengembangkan layanan manajemen percakapan, hardening LLM fallback, rendering Markdown dan visualisasi respons chat; mengimplementasikan widget statistik rekrutmen dan aksi cepat pada dashboard perusahaan, manajemen kriteria lowongan, pengujian fitur chat, serta integrasi dan penggabungan cabang `dev` ke `main`. |
| Muhammad Nabil Fauzan | 5025241024 | `@nabeelz06` | Analisis Sistem, Perancangan Basis Data & Pengujian Fungsional | Menyusun spesifikasi kebutuhan fungsional dan alur pengguna rekrutmen; merancang dokumentasi struktur relasional, kamus data, dan skenario validasi ERD (khususnya sesi chat dan audit logs); mengeksekusi pengujian fungsional end-to-end untuk alur impor kandidat, screening otomatis, dan filter pencarian; serta mengevaluasi konsistensi skor dan rekomendasi AI. |
| Athar Bakhtiar Aziz | 5025241136 | `@aaatharazizzz` | Desain UI/UX, Quality Assurance & Dokumentasi Teknis | Merancang konsistensi tampilan antarmuka pengguna (UI/UX) pada halaman profil, dashboard, detail kandidat, dan penyajian kartu hasil kandidat pada antarmuka chat; melaksanakan pengujian quality assurance termasuk kasus batas (edge-case) parameter input/output tool dan validasi isolasi data; serta menyusun dokumentasi pengguna dan laporan akhir proyek. |
