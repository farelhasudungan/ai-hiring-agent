<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreJobApplicationRequest;
use App\Models\Candidate;
use App\Models\Company;
use App\Models\Job;
use App\Support\CompanySubdomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

class JobApplicationController extends Controller
{
    public function create(Job $job): View
    {
        abort_unless($job->status === 'open', 404);

        return $this->renderForm($job);
    }

    public function createForCompany(Company $company, Job $job): View
    {
        abort_if(CompanySubdomain::isReserved($company->slug), 404);
        abort_unless($job->company_id === $company->id && $job->status === 'open', 404);

        return $this->renderForm($job, $company);
    }

    public function store(StoreJobApplicationRequest $request, Job $job): RedirectResponse
    {
        $this->persistApplication($request, $job);

        return to_route('jobs.apply', $job)->with('application_submitted', true);
    }

    public function storeForCompany(StoreJobApplicationRequest $request, Company $company, Job $job): RedirectResponse
    {
        $this->persistApplication($request, $job, $company);

        return to_route('company.jobs.apply', ['company' => $company, 'job' => $job])
            ->with('application_submitted', true);
    }

    protected function renderForm(Job $job, ?Company $company = null): View
    {
        $job->load(['company', 'questions']);

        return view('jobs.apply', [
            'job' => $job,
            'portalCompany' => $company,
            'formAction' => $company instanceof Company
                ? route('company.jobs.applications.store', ['company' => $company, 'job' => $job])
                : route('jobs.applications.store', $job),
        ]);
    }

    protected function persistApplication(StoreJobApplicationRequest $request, Job $job, ?Company $company = null): void
    {
        $data = $request->validated();
        $disk = Storage::disk();
        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $data, $job, $company, $disk, &$storedPaths): void {
                // Recheck under a lock: a form opened earlier may now be closed.
                $openJob = Job::query()
                    ->whereKey($job->id)
                    ->where('status', 'open')
                    ->when($company instanceof Company, fn ($query) => $query->where('company_id', $company->id))
                    ->lockForUpdate()
                    ->firstOrFail();

                $candidateProfile = $this->buildCandidateProfile($data);

                // Do not overwrite an existing candidate based on an unverified public email.
                $candidate = Candidate::create([
                    'company_id' => $openJob->company_id,
                    'full_name' => $data['full_name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'],
                    'linkedin_url' => $data['linkedin_url'] ?? null,
                    'portfolio_url' => $data['portfolio_url'] ?? null,
                    'source' => 'form',
                ]);

                $application = $openJob->applications()->create([
                    'company_id' => $openJob->company_id,
                    'candidate_id' => $candidate->id,
                    'source' => 'form',
                    'status' => 'received',
                    'submitted_at' => now(),
                    'candidate_profile' => $candidateProfile,
                ]);

                $directory = "applications/{$openJob->company_id}/{$application->id}";
                $resume = $data['resume'];
                $resumeName = $resume->hashName();
                $resumePath = $directory.'/'.$resumeName;
                $storedPaths[] = $resumePath;

                if ($disk->putFileAs($directory, $resume, $resumeName, ['visibility' => 'private']) === false) {
                    throw new RuntimeException('CV tidak dapat disimpan.');
                }

                $application->documents()->create([
                    'type' => 'resume',
                    'file_name' => Str::limit(basename($resume->getClientOriginalName()), 255, ''),
                    'file_path' => $resumePath,
                    'mime_type' => $resume->getMimeType(),
                    'size_bytes' => $resume->getSize(),
                    'parsing_status' => 'pending',
                ]);

                if (filled($data['cover_letter'] ?? null)) {
                    $coverLetter = $data['cover_letter'];
                    $coverPath = $directory.'/'.Str::uuid().'.txt';
                    $storedPaths[] = $coverPath;

                    if (! $disk->put($coverPath, $coverLetter, ['visibility' => 'private'])) {
                        throw new RuntimeException('Cover letter tidak dapat disimpan.');
                    }

                    $application->documents()->create([
                        'type' => 'cover_letter',
                        'file_name' => 'cover-letter.txt',
                        'file_path' => $coverPath,
                        'mime_type' => 'text/plain',
                        'size_bytes' => strlen($coverLetter),
                        'parsing_status' => 'success',
                        'parsed_text' => $coverLetter,
                    ]);
                }

                $additionalDocuments = is_array($data['additional_documents'] ?? null) ? $data['additional_documents'] : [];

                foreach ($additionalDocuments as $index => $docItem) {
                    $uploaded = $docItem['file'] ?? $request->file("additional_documents.{$index}.file");

                    if (! $uploaded instanceof UploadedFile) {
                        continue;
                    }

                    $docStoredName = $uploaded->hashName();
                    $docPath = $directory.'/'.$docStoredName;
                    $storedPaths[] = $docPath;

                    if ($disk->putFileAs($directory, $uploaded, $docStoredName, ['visibility' => 'private']) === false) {
                        throw new RuntimeException('Dokumen pendukung tidak dapat disimpan.');
                    }

                    $originalName = basename($uploaded->getClientOriginalName());
                    $extension = pathinfo($originalName, PATHINFO_EXTENSION);
                    $customLabel = is_string($docItem['label'] ?? null) ? trim($docItem['label']) : '';

                    $displayName = $customLabel !== ''
                        ? ($extension !== '' ? Str::limit($customLabel, 240, '').'.'.$extension : Str::limit($customLabel, 255, ''))
                        : Str::limit($originalName, 255, '');

                    $application->documents()->create([
                        'type' => $docItem['type'],
                        'file_name' => $displayName,
                        'file_path' => $docPath,
                        'mime_type' => $uploaded->getMimeType(),
                        'size_bytes' => $uploaded->getSize(),
                        'parsing_status' => 'pending',
                    ]);
                }

                $questions = $openJob->questions()->get();
                $submittedAnswers = is_array($data['answers'] ?? null) ? $data['answers'] : [];

                foreach ($questions as $question) {
                    $rawAnswer = $submittedAnswers[$question->id] ?? null;

                    if ($question->type === 'file') {
                        $uploaded = $request->file("answers.{$question->id}");

                        if (! $uploaded instanceof UploadedFile) {
                            continue;
                        }

                        $fileName = $uploaded->hashName();
                        $filePath = $directory.'/'.$fileName;
                        $storedPaths[] = $filePath;

                        if ($disk->putFileAs($directory, $uploaded, $fileName, ['visibility' => 'private']) === false) {
                            throw new RuntimeException("Berkas untuk {$question->label} tidak dapat disimpan.");
                        }

                        $document = $application->documents()->create([
                            'type' => 'portfolio',
                            'file_name' => Str::limit(basename($uploaded->getClientOriginalName()), 255, ''),
                            'file_path' => $filePath,
                            'mime_type' => $uploaded->getMimeType(),
                            'size_bytes' => $uploaded->getSize(),
                            'parsing_status' => 'pending',
                        ]);

                        $application->answers()->create([
                            'job_question_id' => $question->id,
                            'question_label' => $question->label,
                            'question_type' => $question->type,
                            'answer_text' => $document->file_name,
                            'document_id' => $document->id,
                        ]);

                        continue;
                    }

                    if ($question->type === 'checkbox') {
                        $values = is_array($rawAnswer)
                            ? array_values(array_unique(array_filter(array_map(
                                static fn (mixed $item): string => trim((string) $item),
                                $rawAnswer,
                            ), static fn (string $item): bool => $item !== '')))
                            : [];

                        if ($values === []) {
                            continue;
                        }

                        $application->answers()->create([
                            'job_question_id' => $question->id,
                            'question_label' => $question->label,
                            'question_type' => $question->type,
                            'answer_text' => implode(', ', $values),
                            'answer_json' => $values,
                        ]);

                        continue;
                    }

                    $textValue = is_scalar($rawAnswer) ? trim((string) $rawAnswer) : '';

                    if ($textValue === '') {
                        continue;
                    }

                    $application->answers()->create([
                        'job_question_id' => $question->id,
                        'question_label' => $question->label,
                        'question_type' => $question->type,
                        'answer_text' => $textValue,
                    ]);
                }

                $application->activityLogs()->create([
                    'candidate_id' => $candidate->id,
                    'action' => 'created',
                    'description' => 'Lamaran dikirim melalui formulir publik.',
                    'meta' => [
                        'data_processing_consent' => true,
                        'consented_at' => now()->toIso8601String(),
                    ],
                ]);
            });
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                try {
                    if (! $disk->delete($storedPaths)) {
                        report(new RuntimeException('Dokumen lamaran yang gagal tidak dapat dibersihkan.'));
                    }
                } catch (Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            if ($exception instanceof FilesystemException) {
                report($exception);
                abort(503, 'Penyimpanan dokumen sedang tidak tersedia. Silakan coba lagi.');
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    protected function buildCandidateProfile(array $data): ?array
    {
        $profile = [];

        if (filled($data['current_location'] ?? null)) {
            $profile['current_location'] = trim((string) $data['current_location']);
        }

        if (filled($data['headline'] ?? null)) {
            $profile['headline'] = trim((string) $data['headline']);
        }

        $experiences = is_array($data['work_experiences'] ?? null) ? array_values($data['work_experiences']) : [];

        if ($experiences !== []) {
            $profile['work_experiences'] = $experiences;
        }

        $educations = is_array($data['educations'] ?? null) ? array_values($data['educations']) : [];

        if ($educations !== []) {
            $profile['educations'] = $educations;
        }

        return $profile === [] ? null : $profile;
    }
}
