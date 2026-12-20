<?php

namespace App\Models;

use Database\Factories\AiProviderSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['company_id', 'provider', 'model', 'api_key'])]
#[Hidden(['api_key'])]
class AiProviderSetting extends Model
{
    /** @use HasFactory<AiProviderSettingFactory> */
    use HasFactory;

    /**
     * Placeholder shown in the form instead of the real key. Submitting it
     * unchanged means "keep the stored key".
     */
    public const KEY_MASK = '••••••••••••';

    /**
     * Id of the default provider from config/ai.php, which has no row.
     */
    public const DEFAULT_ID = 0;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
        ];
    }

    public function isDefault(): bool
    {
        return $this->id === self::DEFAULT_ID;
    }

    /**
     * Short name shown in pickers, e.g. "openai · gpt-4o-mini".
     */
    public function label(): string
    {
        return config("ai.providers.{$this->provider}.label", $this->provider).' · '.$this->model.($this->isDefault() ? ' (default)' : '');
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
