<?php

namespace App\Http\Requests;

use App\Models\ApplicationDocument;
use App\Models\Company;
use App\Models\Job;
use App\Models\JobQuestion;
use App\Support\CompanySubdomain;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class StoreJobApplicationRequest extends FormRequest
{
    /** @var Collection<int, JobQuestion>|null */
    protected ?Collection $cachedQuestions = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $job = $this->route('job');
        $company = $this->route('company');

        abort_unless($job instanceof Job && $job->status === 'open', 404);

        if ($company instanceof Company) {
            abort_if(CompanySubdomain::isReserved($company->slug), 404);
            abort_unless($job->company_id === $company->id, 404);
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:50'],
            'current_location' => ['nullable', 'string', 'max:150'],
            'headline' => ['nullable', 'string', 'max:255'],
            'linkedin_url' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'portfolio_url' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'resume' => ['required', File::types(['pdf', 'docx'])->max(5120), 'extensions:pdf,docx'],
            'cover_letter' => ['nullable', 'string', 'max:10000'],
            'work_experiences' => ['nullable', 'array', 'max:10'],
            'work_experiences.*.title' => ['required', 'string', 'max:150'],
            'work_experiences.*.company' => ['required', 'string', 'max:150'],
            'work_experiences.*.period' => ['nullable', 'string', 'max:100'],
            'work_experiences.*.description' => ['nullable', 'string', 'max:1500'],
            'educations' => ['nullable', 'array', 'max:10'],
            'educations.*.institution' => ['required', 'string', 'max:150'],
            'educations.*.degree' => ['nullable', 'string', 'max:150'],
            'educations.*.graduation_year' => ['nullable', 'string', 'max:20'],
            'additional_documents' => ['nullable', 'array', 'max:5'],
            'additional_documents.*.type' => ['required', 'string', Rule::in(array_keys(ApplicationDocument::supportingTypeOptions()))],
            'additional_documents.*.label' => ['nullable', 'string', 'max:120'],
            'additional_documents.*.file' => ['required', File::types(['pdf', 'docx', 'png', 'jpg', 'jpeg'])->max(5120), 'extensions:pdf,docx,png,jpg,jpeg'],
            'answers' => ['nullable', 'array'],
            'consent' => ['required', 'accepted'],
        ];

        foreach ($this->jobQuestions() as $question) {
            $field = "answers.{$question->id}";
            $presence = $question->is_required ? ['required'] : ['nullable'];

            $rules[$field] = match ($question->type) {
                'textarea' => [...$presence, 'string', 'max:5000'],
                'number' => [...$presence, 'numeric'],
                'email' => [...$presence, 'string', 'email', 'max:255'],
                'url' => [...$presence, 'string', 'url:http,https', 'max:255'],
                'date' => [...$presence, 'date'],
                'select', 'radio' => [...$presence, 'string', Rule::in($question->normalizedOptions())],
                'checkbox' => [...$presence, 'array', 'max:30'],
                'yes_no' => [...$presence, 'string', Rule::in(['yes', 'no'])],
                'file' => [...$presence, File::types(['pdf', 'docx', 'png', 'jpg', 'jpeg'])->max(5120), 'extensions:pdf,docx,png,jpg,jpeg'],
                default => [...$presence, 'string', 'max:500'],
            };

            if ($question->type === 'checkbox') {
                $rules["{$field}.*"] = ['string', Rule::in($question->normalizedOptions())];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        $attributes = [
            'current_location' => 'Lokasi saat ini',
            'headline' => 'Ringkasan profil',
            'work_experiences.*.title' => 'Posisi pekerjaan',
            'work_experiences.*.company' => 'Nama perusahaan',
            'work_experiences.*.period' => 'Periode kerja',
            'work_experiences.*.description' => 'Deskripsi pekerjaan',
            'educations.*.institution' => 'Institusi pendidikan',
            'educations.*.degree' => 'Gelar atau jurusan',
            'educations.*.graduation_year' => 'Tahun lulus',
            'additional_documents.*.type' => 'Jenis dokumen pendukung',
            'additional_documents.*.label' => 'Nama dokumen pendukung',
            'additional_documents.*.file' => 'Berkas dokumen pendukung',
        ];

        foreach ($this->jobQuestions() as $question) {
            $attributes["answers.{$question->id}"] = $question->label;
            $attributes["answers.{$question->id}.*"] = $question->label;
        }

        return $attributes;
    }

    protected function prepareForValidation(): void
    {
        $updates = [];

        if (is_string($this->input('email'))) {
            $updates['email'] = Str::lower(trim($this->input('email')));
        }

        foreach (['current_location', 'headline'] as $field) {
            if (is_string($this->input($field))) {
                $trimmed = trim($this->input($field));
                $updates[$field] = $trimmed === '' ? null : $trimmed;
            }
        }

        if (is_array($this->input('work_experiences'))) {
            $updates['work_experiences'] = $this->filterFilledRows($this->input('work_experiences'), ['title', 'company', 'period', 'description']);
        }

        if (is_array($this->input('educations'))) {
            $updates['educations'] = $this->filterFilledRows($this->input('educations'), ['institution', 'degree', 'graduation_year']);
        }

        if (is_array($this->all()['additional_documents'] ?? null)) {
            $filteredDocs = [];

            foreach ($this->all()['additional_documents'] as $index => $doc) {
                if (! is_array($doc)) {
                    continue;
                }

                $file = $this->file("additional_documents.{$index}.file");
                $label = is_string($doc['label'] ?? null) ? trim($doc['label']) : '';

                if ($file === null && $label === '') {
                    continue;
                }

                $filteredDocs[$index] = [
                    'type' => is_string($doc['type'] ?? null) ? trim($doc['type']) : '',
                    'label' => $label === '' ? null : $label,
                    'file' => $file,
                ];
            }

            $updates['additional_documents'] = $filteredDocs;
        }

        if ($updates !== []) {
            $this->merge($updates);
        }
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $messages = [
            'full_name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Masukkan alamat email yang valid.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'resume.required' => 'CV wajib diunggah.',
            'resume.uploaded' => 'CV gagal diunggah. Periksa batas upload server dan coba lagi.',
            'resume.mimes' => 'CV harus berupa berkas PDF atau DOCX.',
            'resume.extensions' => 'Ekstensi CV harus PDF atau DOCX.',
            'resume.max' => 'Ukuran CV maksimal 5 MB.',
            'additional_documents.*.type.required' => 'Pilih jenis dokumen pendukung.',
            'additional_documents.*.type.in' => 'Jenis dokumen pendukung tidak valid.',
            'additional_documents.*.file.required' => 'Berkas dokumen pendukung wajib diunggah.',
            'additional_documents.*.file.mimes' => 'Dokumen pendukung harus berupa PDF, DOCX, PNG, atau JPG.',
            'additional_documents.*.file.extensions' => 'Ekstensi dokumen pendukung harus PDF, DOCX, PNG, atau JPG.',
            'additional_documents.*.file.max' => 'Ukuran dokumen pendukung maksimal 5 MB.',
            'consent.required' => 'Persetujuan pemrosesan data wajib diberikan.',
            'consent.accepted' => 'Persetujuan pemrosesan data wajib diberikan.',
        ];

        foreach ($this->jobQuestions() as $question) {
            $field = "answers.{$question->id}";
            $messages["{$field}.required"] = "{$question->label} wajib diisi.";
            $messages["{$field}.in"] = "Pilihan untuk {$question->label} tidak valid.";
            $messages["{$field}.*.in"] = "Pilihan untuk {$question->label} tidak valid.";
            $messages["{$field}.url"] = "{$question->label} harus berupa URL http/https yang valid.";
            $messages["{$field}.email"] = "{$question->label} harus berupa alamat email yang valid.";
            $messages["{$field}.numeric"] = "{$question->label} harus berupa angka.";
            $messages["{$field}.date"] = "{$question->label} harus berupa tanggal yang valid.";
            $messages["{$field}.mimes"] = "{$question->label} harus berupa PDF, DOCX, PNG, atau JPG.";
            $messages["{$field}.extensions"] = "Ekstensi berkas untuk {$question->label} harus PDF, DOCX, PNG, atau JPG.";
            $messages["{$field}.max"] = $question->type === 'file'
                ? "Ukuran berkas untuk {$question->label} maksimal 5 MB."
                : "{$question->label} melebihi batas panjang yang diizinkan.";
        }

        return $messages;
    }

    /** @return Collection<int, JobQuestion> */
    protected function jobQuestions(): Collection
    {
        if ($this->cachedQuestions !== null) {
            return $this->cachedQuestions;
        }

        $job = $this->route('job');

        return $this->cachedQuestions = $job instanceof Job
            ? $job->questions()->get()
            : collect();
    }

    /**
     * @param  array<mixed>  $rows
     * @param  list<string>  $keys
     * @return list<array<string, ?string>>
     */
    protected function filterFilledRows(array $rows, array $keys): array
    {
        $filtered = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $normalized = [];
            $hasValue = false;

            foreach ($keys as $key) {
                $value = is_string($row[$key] ?? null) ? trim($row[$key]) : '';
                $normalized[$key] = $value === '' ? null : $value;

                if ($value !== '') {
                    $hasValue = true;
                }
            }

            if ($hasValue) {
                $filtered[] = $normalized;
            }
        }

        return $filtered;
    }
}
