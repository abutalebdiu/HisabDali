<?php

namespace App\Modules\Zakat\Models;

use App\Models\Voucher;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M13.19 Zakat that was given: with a voucher when it was the money of a
 * business (the voucher says how much and whether it still stands), without
 * one when it came out of the own pocket. Written only by Support\Givings.
 * Added by hand (batch 26).
 */
class ZakatPayment extends Model
{
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'zakat_payments';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['paid_on' => 'date:Y-m-d', 'undone_at' => 'datetime'];
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    public function stands(): bool
    {
        return $this->voucher_id !== null ? (bool) $this->voucher?->isPosted() : $this->undone_at === null;
    }

    public function paisa(): int
    {
        return $this->voucher_id !== null ? (int) $this->voucher?->total_paisa : (int) ($this->words()['paisa'] ?? 0);
    }

    /** To whom, in the person's own words; often empty. */
    public function whom(): string
    {
        return (string) ($this->words()['whom'] ?? '');
    }

    /** @return array<string, mixed> */
    private function words(): array
    {
        return (array) json_decode((string) $this->data, true);
    }
}
