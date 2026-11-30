<?php

namespace App\Filament\Resources\Applications\Schemas;

use App\Models\AiScreening;
use App\Models\Application;
use App\Models\ApplicationAnswer;
use App\Models\ApplicationDocument;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ApplicationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Data kandidat')->columns(2)->schema([
                    TextEntry::make('candidate.full_name')->label('Nama kandidat'),
                    TextEntry::make('candidate.email')->label('Email'),
                    TextEntry::make('candidate.phone')->label('Telepon')->placeholder('—'),
                    TextEntry::make('candidate.linkedin_url')->label('LinkedIn')->placeholder('—'),
                    TextEntry::make('candidate.portfolio_url')->label('Portofolio')->placeholder('—'),
                    TextEntry::make('candidate_profile.current_location')
                        ->label('Lokasi saat ini')
                        ->placeholder('—')
                        ->visible(fn (Application $record): bool => filled(data_get($record->candidate_profile, 'current_location'))),
                    TextEntry::make('candidate_profile.headline')
                        ->label('Ringkasan profil')
                        ->placeholder('—')
                        ->columnSpanFull()
                        ->visible(fn (Application $record): bool => filled(data_get($record->candidate_profile, 'headline'))),
                ]),
                Section::make('Lamaran')->columns(2)->schema([
                    TextEntry::make('job.title')->label('Lowongan'),
                    TextEntry::make('source')->label('Sumber')
                        ->formatStateUsing(fn (string $state): string => Application::sourceOptions()[$state] ?? $state),
                    TextEntry::make('status')->label('Status')
                        ->formatStateUsing(fn (string $state): string => Application::statusOptions()[$state] ?? $state),
                    TextEntry::make('submitted_at')->label('Tanggal melamar')->dateTime('d M Y H:i'),
                    TextEntry::make('latest_match_score')->label('Skor')
                        ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state}/100" : 'Belum dinilai')
                        ->placeholder('Belum dinilai'),
                    TextEntry::make('reviewer.name')->label('Direview oleh')->placeholder('—'),
                    TextEntry::make('reviewed_at')->label('Terakhir diubah statusnya')->dateTime('d M Y H:i')->placeholder('—'),
                    TextEntry::make('notes')->label('Catatan')->placeholder('Belum ada catatan')->columnSpanFull(),
                ]),
                Section::make('Analisis & Penilaian Kriteria (AI)')
                    ->description('Evaluasi otomatis berdasarkan kriteria dan bobot penilaian lowongan. Rekomendasi bersifat advisory — keputusan akhir tetap berada di tangan tim HR.')
                    ->visible(fn (Application $record): bool => $record->latestAiScreening !== null)
                    ->columns(2)
                    ->schema([
                        TextEntry::make('latestAiScreening.error_message')
                            ->label('Status analisis gagal')
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'failed')
                            ->columnSpanFull(),
                        TextEntry::make('latestAiScreening.match_score')
                            ->label('Skor kecocokan tertimbang')
                            ->badge()
                            ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state} / 100" : '—')
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'),
                        TextEntry::make('latestAiScreening.recommendation')
                            ->label('Rekomendasi AI (Advisory)')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => AiScreening::recommendationOptions()[$state ?? ''] ?? '—')
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'),
                        TextEntry::make('latestAiScreening.model_name')
                            ->label('Model AI')
                            ->placeholder('—'),
                        TextEntry::make('latestAiScreening.completed_at')
                            ->label('Waktu analisis')
                            ->dateTime('d M Y H:i')
                            ->placeholder('—'),
                        TextEntry::make('latestAiScreening.parsed_response.document_audit.resume_is_valid_cv')
                            ->label('Validasi berkas CV')
                            ->badge()
                            ->formatStateUsing(function (mixed $state, Application $record): string {
                                $detected = (string) data_get($record->latestAiScreening?->parsed_response, 'document_audit.resume_detected_type', 'CV/Resume');

                                return $state === false ? "Tidak Valid ({$detected})" : "Valid ({$detected})";
                            })
                            ->color(fn (mixed $state): string => $state === false ? 'danger' : 'primary')
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'
                                && data_get($record->latestAiScreening?->parsed_response, 'document_audit') !== null),
                        TextEntry::make('latestAiScreening.parsed_response.document_audit.form_answers_quality')
                            ->label('Kualitas jawaban formulir')
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                'valid' => 'Baik & Relevan',
                                'partial' => 'Sebagian Relevan',
                                'low_effort' => 'Minim / Asal Isi',
                                'irrelevant' => 'Tidak Relevan',
                                default => '—',
                            })
                            ->color(fn (?string $state): string => in_array($state, ['low_effort', 'irrelevant'], true) ? 'danger' : 'primary')
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'
                                && data_get($record->latestAiScreening?->parsed_response, 'document_audit') !== null),
                        TextEntry::make('latestAiScreening.parsed_response.document_audit.resume_validation_reason')
                            ->label('Catatan validasi dokumen')
                            ->columnSpanFull()
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'
                                && filled(data_get($record->latestAiScreening?->parsed_response, 'document_audit.resume_validation_reason'))),
                        TextEntry::make('latestAiScreening.parsed_response.document_audit.form_answers_notes')
                            ->label('Catatan kualitas jawaban formulir')
                            ->columnSpanFull()
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'
                                && filled(data_get($record->latestAiScreening?->parsed_response, 'document_audit.form_answers_notes'))),
                        TextEntry::make('latestAiScreening.summary')
                            ->label('Ringkasan penilaian')
                            ->columnSpanFull()
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'),
                        RepeatableEntry::make('latestAiScreening.parsed_response.criteria_scores')
                            ->label('Rincian skor per kriteria & bobot')
                            ->columnSpanFull()
                            ->columns(4)
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'
                                && ! empty(data_get($record->latestAiScreening?->parsed_response, 'criteria_scores')))
                            ->schema([
                                TextEntry::make('name')->label('Kriteria')->columnSpan(2),
                                TextEntry::make('weight')->label('Bobot')
                                    ->formatStateUsing(fn (mixed $state): string => $state.'%'),
                                TextEntry::make('score')->label('Skor')
                                    ->badge()
                                    ->formatStateUsing(fn (mixed $state): string => $state.'/100'),
                                TextEntry::make('reasoning')->label('Alasan penilaian')->columnSpanFull(),
                            ]),
                        TextEntry::make('latestAiScreening.matched_skills')
                            ->label('Keahlian cocok')
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->placeholder('—')
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'),
                        TextEntry::make('latestAiScreening.missing_skills')
                            ->label('Keahlian belum terpenuhi')
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->placeholder('Tidak ada')
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'),
                        TextEntry::make('latestAiScreening.risk_flags')
                            ->label('Hal yang perlu diverifikasi saat wawancara')
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->placeholder('Tidak ada catatan risiko')
                            ->columnSpanFull()
                            ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success'),
                    ]),
                Section::make('Hasil Ekstraksi CV (AI)')
                    ->description('Pengalaman, keahlian, dan pendidikan yang diekstrak AI dari CV dan dokumen pelamar agar informasi penting mudah ditemukan.')
                    ->visible(fn (Application $record): bool => $record->latestAiScreening?->status === 'success')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('latestAiScreening.experience_years')
                            ->label('Estimasi pengalaman relevan')
                            ->formatStateUsing(fn (?int $state): string => $state !== null ? "{$state} tahun" : '—')
                            ->placeholder('—'),
                        TextEntry::make('latestAiScreening.education_level')
                            ->label('Pendidikan tertinggi')
                            ->placeholder('—'),
                        TextEntry::make('latestAiScreening.candidate_skills')
                            ->label('Keahlian terdeteksi dari CV')
                            ->badge()
                            ->placeholder('—')
                            ->columnSpanFull(),
                        RepeatableEntry::make('latestAiScreening.parsed_response.extracted.experiences')
                            ->label('Pengalaman kerja terekstrak')
                            ->columnSpanFull()
                            ->columns(3)
                            ->placeholder('Belum ada pengalaman kerja terdeteksi di CV.')
                            ->schema([
                                TextEntry::make('role')->label('Posisi'),
                                TextEntry::make('company')->label('Perusahaan'),
                                TextEntry::make('period')->label('Periode')->placeholder('—'),
                                TextEntry::make('highlights')->label('Sorotan')->placeholder('—')->columnSpanFull(),
                            ]),
                        RepeatableEntry::make('latestAiScreening.parsed_response.extracted.educations')
                            ->label('Pendidikan terekstrak')
                            ->columnSpanFull()
                            ->columns(4)
                            ->placeholder('Belum ada riwayat pendidikan terdeteksi di CV.')
                            ->schema([
                                TextEntry::make('institution')->label('Institusi'),
                                TextEntry::make('degree')->label('Gelar / Jurusan')->placeholder('—'),
                                TextEntry::make('year')->label('Periode / Tahun')->placeholder('—'),
                                TextEntry::make('gpa')->label('IPK / Nilai')->placeholder('—'),
                            ]),
                    ]),
                Section::make('Pengalaman & Pendidikan')
                    ->visible(fn (Application $record): bool => ! empty(data_get($record->candidate_profile, 'work_experiences'))
                        || ! empty(data_get($record->candidate_profile, 'educations')))
                    ->schema([
                        RepeatableEntry::make('candidate_profile.work_experiences')
                            ->label('Pengalaman kerja')
                            ->visible(fn (Application $record): bool => ! empty(data_get($record->candidate_profile, 'work_experiences')))
                            ->columns(2)
                            ->schema([
                                TextEntry::make('title')->label('Posisi'),
                                TextEntry::make('company')->label('Perusahaan'),
                                TextEntry::make('period')->label('Periode')->placeholder('—'),
                                TextEntry::make('description')->label('Deskripsi')->placeholder('—')->columnSpanFull(),
                            ]),
                        RepeatableEntry::make('candidate_profile.educations')
                            ->label('Pendidikan')
                            ->visible(fn (Application $record): bool => ! empty(data_get($record->candidate_profile, 'educations')))
                            ->columns(3)
                            ->schema([
                                TextEntry::make('institution')->label('Institusi'),
                                TextEntry::make('degree')->label('Gelar / Jurusan')->placeholder('—'),
                                TextEntry::make('graduation_year')->label('Tahun lulus')->placeholder('—'),
                            ]),
                    ]),
                Section::make('Jawaban Pertanyaan Lamaran')
                    ->visible(fn (Application $record): bool => $record->answers->isNotEmpty())
                    ->schema([
                        RepeatableEntry::make('answers')
                            ->hiddenLabel()
                            ->columns(2)
                            ->schema([
                                TextEntry::make('question_label')->label('Pertanyaan'),
                                TextEntry::make('formatted_answer')
                                    ->label('Jawaban')
                                    ->state(fn (ApplicationAnswer $record): string => $record->displayValue())
                                    ->url(fn (ApplicationAnswer $record): ?string => $record->document_id !== null
                                        ? route('filament.admin.application-documents.show', [
                                            'application' => $record->application_id,
                                            'document' => $record->document_id,
                                        ])
                                        : null),
                            ]),
                    ]),
                Section::make('Dokumen')->schema([
                    RepeatableEntry::make('documents')->hiddenLabel()->placeholder('Belum ada dokumen')->columns(4)->schema([
                        TextEntry::make('type')->label('Jenis')
                            ->badge()
                            ->formatStateUsing(fn (string $state): string => ApplicationDocument::typeOptions()[$state] ?? $state),
                        TextEntry::make('file_name')->label('Nama dokumen'),
                        TextEntry::make('download')->label('Download')->state('Unduh dokumen')
                            ->url(fn (ApplicationDocument $record): string => route('filament.admin.application-documents.show', [
                                'application' => $record->application_id, 'document' => $record->id,
                            ])),
                        TextEntry::make('preview')->label('Preview')->state('Lihat PDF')->openUrlInNewTab()
                            ->visible(fn (ApplicationDocument $record): bool => $record->mime_type === 'application/pdf')
                            ->url(fn (ApplicationDocument $record): string => route('filament.admin.application-documents.show', [
                                'application' => $record->application_id, 'document' => $record->id, 'preview' => 1,
                            ])),
                    ]),
                ]),
            ]);
    }
}
