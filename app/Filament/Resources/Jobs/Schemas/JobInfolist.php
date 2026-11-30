<?php

namespace App\Filament\Resources\Jobs\Schemas;

use App\Models\Job;
use App\Models\JobQuestion;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class JobInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Detail Lowongan')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('title')->label('Judul lowongan')->columnSpanFull(),
                        TextEntry::make('department')->label('Departemen')->placeholder('—'),
                        TextEntry::make('location')->label('Lokasi')->placeholder('—'),
                        TextEntry::make('status')->label('Status'),
                        TextEntry::make('min_experience_years')->label('Pengalaman minimum (tahun)')->placeholder('—'),
                        TextEntry::make('description')->label('Deskripsi')->columnSpanFull(),
                        TextEntry::make('requirements')->label('Persyaratan')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('required_skills')->label('Keterampilan wajib')->listWithLineBreaks()->bulleted(),
                        TextEntry::make('nice_to_have')->label('Keterampilan tambahan')->listWithLineBreaks()->bulleted()->placeholder('—'),
                        TextEntry::make('company_portal_url')->label('Link portal karier (Subdomain)')
                            ->state(fn (Job $record): string => $record->portalUrl())
                            ->url(fn (Job $record): string => $record->portalUrl())
                            ->openUrlInNewTab()->copyable()->columnSpanFull()
                            ->visible(fn (Job $record): bool => $record->status === 'open'),
                        TextEntry::make('company_portal_apply_url')->label('Link lamaran (Subdomain)')
                            ->state(fn (Job $record): string => $record->applyUrl())
                            ->url(fn (Job $record): string => $record->applyUrl())
                            ->openUrlInNewTab()->copyable()->columnSpanFull()
                            ->visible(fn (Job $record): bool => $record->status === 'open'),
                        TextEntry::make('public_application_url')->label('Link lamaran publik')
                            ->state(fn (Job $record): string => route('jobs.apply', $record))
                            ->url(fn (Job $record): string => route('jobs.apply', $record))
                            ->openUrlInNewTab()->copyable()->columnSpanFull()
                            ->visible(fn (Job $record): bool => $record->status === 'open'),
                        TextEntry::make('created_at')->label('Dibuat')->dateTime('d M Y H:i'),
                        TextEntry::make('updated_at')->label('Diperbarui')->dateTime('d M Y H:i'),
                    ]),
                Section::make('Kriteria & Bobot Penilaian AI')
                    ->description(fn (Job $record): string => $record->criteria->isNotEmpty()
                        ? 'Setiap pelamar pada lowongan ini dinilai oleh AI menggunakan kriteria dan bobot berikut.'
                        : 'Menggunakan rubrik penilaian standar Roku. Edit lowongan untuk menyesuaikan kriteria & bobot khusus.')
                    ->schema([
                        RepeatableEntry::make('effective_criteria')
                            ->hiddenLabel()
                            ->state(fn (Job $record): array => $record->effectiveCriteria())
                            ->columns(3)
                            ->schema([
                                TextEntry::make('name')->label('Kriteria'),
                                TextEntry::make('normalized_weight')->label('Bobot efektif')
                                    ->badge()
                                    ->formatStateUsing(fn (mixed $state): string => $state.'%'),
                                TextEntry::make('description')->label('Indikator')->placeholder('—'),
                            ]),
                    ]),
                Section::make('Pertanyaan Formulir Lamaran')
                    ->schema([
                        RepeatableEntry::make('questions')
                            ->hiddenLabel()
                            ->placeholder('Belum ada pertanyaan tambahan untuk lowongan ini.')
                            ->columns(3)
                            ->schema([
                                TextEntry::make('label')->label('Pertanyaan'),
                                TextEntry::make('type')->label('Tipe input')
                                    ->formatStateUsing(fn (string $state): string => JobQuestion::typeOptions()[$state] ?? $state),
                                TextEntry::make('is_required')->label('Sifat')
                                    ->formatStateUsing(fn (bool $state): string => $state ? 'Wajib diisi' : 'Opsional'),
                                TextEntry::make('options')->label('Pilihan')
                                    ->formatStateUsing(fn (mixed $state): string => is_array($state) ? implode(', ', $state) : '—')
                                    ->visible(fn (JobQuestion $record): bool => $record->requiresOptions())
                                    ->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }
}
