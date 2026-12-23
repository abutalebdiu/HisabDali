<?php

namespace App\Modules\QrCodes\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Support\Casts\JsonObject;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * M35.01 The QR code of a business, an asset or a lot. Rows are written only
 * by App\Modules\QrCodes\Support\QrCodes. The public page and the admin have
 * no business open: they read with withoutGlobalScope('business'). Added by
 * hand (batch 18).
 */
class QrCode extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const BUSINESS = 'business';

    public const ASSET = 'asset';

    public const LOT = 'lot';

    public const KINDS = [self::BUSINESS, self::ASSET, self::LOT];

    public const ON = 'on';

    public const OFF = 'off';

    /** A new one was made for the same record; this sticker says so. */
    public const REPLACED = 'replaced';

    protected $table = 'qr_codes';

    protected $guarded = ['*'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return [
            'shows' => JsonObject::class,
            // Batch 23 (M35.04): may people write to the owner here? Null = as set for the kind.
            'messages' => 'boolean',
            'changed_at' => 'datetime',
            'stopped_at' => 'datetime',
        ];
    }

    public function scans(): HasMany
    {
        return $this->hasMany(QrScan::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stopper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public function replacement(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_id')->withoutGlobalScope('business');
    }

    public function isCurrent(): bool
    {
        return $this->state !== self::REPLACED;
    }

    public function isStopped(): bool
    {
        return $this->stopped_at !== null;
    }

    /** Switched on by the owner and not stopped by HisabDali. The business must be open too (QrPage::why). */
    public function isOn(): bool
    {
        return $this->state === self::ON && ! $this->isStopped();
    }

    /** on, off, replaced or stopped, for lang qr_codes.states. */
    public function stateKey(): string
    {
        return $this->isStopped() && $this->isCurrent() ? 'stopped' : (string) $this->state;
    }

    public function stateLabel(): string
    {
        return (string) __('qr_codes.states.'.$this->stateKey());
    }

    /** "৪৮২৭ ১৯৩৬ ৫০২১" as printed under the picture. */
    public function numberText(): string
    {
        return Display::digits(trim(chunk_split((string) $this->number, 4, ' ')));
    }

    /** The web address in the picture. */
    public function url(): string
    {
        return route('qr.show', ['token' => $this->token]);
    }

    public function auditType(): string
    {
        return 'qr_code';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
