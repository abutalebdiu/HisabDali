<?php

namespace App\Modules\Zakat\Models;

use App\Models\Business;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.19 A sheet of zakat, of a business or of a person. Not bound to the
 * open business by a scope, because a person's sheet belongs to none: read
 * it only through Support\Sheets::find() and ::list(), which ask whose it
 * is. Written only by Support\Sheets. Added by hand (batch 26).
 */
class ZakatSheet extends Model
{
    use EncryptsSensitive;
    use HasUuids;

    public const BUSINESS = 'business';

    public const PERSONAL = 'personal';

    public const DRAFT = 'draft';

    public const FINAL = 'final';

    public const REPLACED = 'replaced';

    protected $table = 'zakat_sheets';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['on_day' => 'date:Y-m-d', 'version_no' => 'integer', 'priced_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isPersonal(): bool
    {
        return $this->kind === self::PERSONAL;
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    public function isFinal(): bool
    {
        return $this->state === self::FINAL;
    }

    /** Choices, prices, weights and lines (Support\Sheets says what is in it). @return array<string, mixed> */
    public function content(): array
    {
        return (array) json_decode((string) $this->data, true);
    }

    /** The number is only for the log: never whose sheet or how much. */
    public function auditLabel(): string
    {
        return __('zakat.audit.label', ['day' => $this->on_day->format('d-m-Y'), 'no' => $this->version_no], 'bn');
    }
}
