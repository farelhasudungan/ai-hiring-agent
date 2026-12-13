# Progres

## Selesai

1. Auth: login, signup, dan pembuatan company setelah signup.
2. CRUD job posting dengan skill wajib, skill tambahan, dan minimal pengalaman.
3. Intake kandidat per job posting:
    - upload PDF atau ZIP berisi PDF, disimpan di disk lokal atau Cloudflare R2 (`INTAKE_DISK`)
    - import CSV dari Google Sheet, satu baris satu kandidat
    - link Google Drive di sheet diunduh oleh queue job `DownloadLinkedDocument`
    - deteksi duplikat dengan hash isi dokumen
4. Parsing PDF ke teks lewat queue job `ParseApplicationDocument`.
5. AI screening dan scoring: dijalankan manual oleh recruiter, hasil berupa skor 0-100, rekomendasi, skill yang cocok dan yang kurang, semua skill kandidat, lama pengalaman, pendidikan terakhir, serta ringkasan Markdown.
6. Pengaturan AI per company: Claude, OpenAI, Gemini, dan OpenRouter, dengan fallback ke provider berikutnya bila satu gagal.
7. Chat AI untuk mencari kandidat, memakai tool calling (`search_candidates`, `count_candidates`, `get_candidate_detail`).
8. Halaman detail kandidat: dokumen, teks hasil parsing, dan hasil AI.
9. Keputusan HR: recruiter memilih Shortlisted, Interview, Hired, atau Rejected beserta catatan di halaman detail kandidat. Setiap perubahan status dicatat di `activity_logs`. Kandidat yang sudah diputuskan tidak ikut AI screening massal dan statusnya tidak diubah oleh intake.
10. Dashboard dengan jumlah job posting dan jumlah lamaran.

## Belum ada

- Form lamaran publik untuk kandidat. Fitur form dihapus oleh migration `2026_11_16_023044_drop_form_feature`.
- Email atau notifikasi ke kandidat.
- Activity log hanya ditulis saat intake dan saat keputusan HR, dan belum tampil di UI.
- Aksi untuk status `archived`.
