<?php

namespace App\Filament\Resources\Jobs\Schemas;

use App\Models\JobQuestion;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class JobForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Detail Lowongan')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')->label('Judul lowongan')->required()->maxLength(255)->columnSpanFull(),
                        TextInput::make('department')->label('Departemen')->maxLength(255),
                        TextInput::make('location')->label('Lokasi')->maxLength(255),
                        Select::make('status')->label('Status')->required()->default('draft')->options([
                            'draft' => 'Draft',
                            'open' => 'Open',
                            'closed' => 'Closed',
                        ]),
                        TextInput::make('min_experience_years')->label('Pengalaman minimum (tahun)')
                            ->numeric()->integer()->minValue(0)->maxValue(2147483647),
                        Textarea::make('description')->label('Deskripsi')->required()->maxLength(10000)->rows(6)->columnSpanFull(),
                        Textarea::make('requirements')->label('Persyaratan')->maxLength(10000)->rows(4)->columnSpanFull(),
                        TagsInput::make('required_skills')->label('Keterampilan wajib')->required()
                            ->rules(['array', 'min:1', 'max:50'])
                            ->nestedRecursiveRules(['required', 'string', 'max:100']),
                        TagsInput::make('nice_to_have')->label('Keterampilan tambahan')
                            ->rules(['nullable', 'array', 'max:50'])
                            ->nestedRecursiveRules(['required', 'string', 'max:100']),
                    ]),

                Section::make('Kriteria & Bobot Penilaian AI')
                    ->description('Tentukan kriteria dan bobot penilaian lowongan ini. AI akan membandingkan setiap pelamar dengan kebutuhan dan bobot penilaian yang sama. Jika dikosongkan, sistem menggunakan rubrik standar (Keahlian 40%, Pengalaman 35%, Pendidikan 15%, Profil & Jawaban 10%).')
                    ->schema([
                        Repeater::make('criteria')
                            ->relationship('criteria')
                            ->orderColumn('sort_order')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('Tambah kriteria penilaian')
                            ->collapsible()
                            ->cloneable()
                            ->itemLabel(fn (array $state): string => filled($state['name'] ?? null)
                                ? $state['name'].' (Bobot '.($state['weight'] ?? 25).')'
                                : 'Kriteria baru')
                            ->columns(3)
                            ->schema([
                                TextInput::make('name')
                                    ->label('Nama kriteria')
                                    ->placeholder('Contoh: Keahlian Laravel & Arsitektur Backend')
                                    ->required()
                                    ->maxLength(150)
                                    ->columnSpan(2),
                                TextInput::make('weight')
                                    ->label('Bobot')
                                    ->numeric()
                                    ->integer()
                                    ->required()
                                    ->default(25)
                                    ->minValue(1)
                                    ->maxValue(100)
                                    ->suffix('poin')
                                    ->helperText('Dinormalisasi otomatis ke 100%.'),
                                Textarea::make('description')
                                    ->label('Indikator penilaian (opsional)')
                                    ->placeholder('Jelaskan hal yang dicari HR pada kriteria ini agar penilaian AI konsisten.')
                                    ->rows(2)
                                    ->maxLength(1000)
                                    ->columnSpanFull(),
                            ]),
                    ]),

                Section::make('Pertanyaan & Dokumen Formulir Lamaran')
                    ->description('Tambahkan pertanyaan atau permintaan berkas khusus (seperti Transkrip Nilai, Ijazah, Sertifikat, atau Portofolio) untuk lowongan ini.')
                    ->schema([
                        Repeater::make('questions')
                            ->relationship('questions')
                            ->orderColumn('sort_order')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('Tambah pertanyaan')
                            ->collapsible()
                            ->cloneable()
                            ->itemLabel(fn (array $state): string => filled($state['label'] ?? null)
                                ? $state['label'].' ('.(JobQuestion::typeOptions()[$state['type'] ?? 'text'] ?? 'Teks singkat').')'
                                : 'Pertanyaan baru')
                            ->columns(2)
                            ->schema([
                                TextInput::make('label')
                                    ->label('Pertanyaan / Label input')
                                    ->placeholder('Contoh: Berapa ekspektasi gaji bulanan Anda?')
                                    ->required()
                                    ->maxLength(255)
                                    ->columnSpanFull(),
                                Select::make('type')
                                    ->label('Tipe input')
                                    ->required()
                                    ->default('text')
                                    ->options(JobQuestion::typeOptions())
                                    ->live(),
                                Toggle::make('is_required')
                                    ->label('Wajib diisi')
                                    ->default(false)
                                    ->inline(false),
                                TextInput::make('placeholder')
                                    ->label('Placeholder (opsional)')
                                    ->maxLength(255)
                                    ->visible(fn (Get $get): bool => in_array($get('type') ?? 'text', ['text', 'textarea', 'number', 'email', 'url'], true)),
                                TextInput::make('help_text')
                                    ->label('Teks bantuan (opsional)')
                                    ->maxLength(500)
                                    ->columnSpan(fn (Get $get): int => in_array($get('type') ?? 'text', ['text', 'textarea', 'number', 'email', 'url'], true) ? 1 : 2),
                                TagsInput::make('options')
                                    ->label('Pilihan jawaban')
                                    ->placeholder('Ketik pilihan lalu tekan Enter')
                                    ->helperText('Tambahkan minimal 2 pilihan untuk dropdown, pilihan tunggal, atau pilihan ganda.')
                                    ->visible(fn (Get $get): bool => in_array($get('type'), JobQuestion::choiceTypes(), true))
                                    ->required(fn (Get $get): bool => in_array($get('type'), JobQuestion::choiceTypes(), true))
                                    ->rules(fn (Get $get): array => in_array($get('type'), JobQuestion::choiceTypes(), true)
                                        ? ['array', 'min:2', 'max:30']
                                        : ['nullable', 'array'])
                                    ->nestedRecursiveRules(['required', 'string', 'max:150'])
                                    ->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }
}
