<?php

namespace App\Modules\RentTaxes\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\Voucher;
use App\Modules\Properties\Support\RentSettings;
use App\Support\Display;
use App\Support\Security\EncryptsSensitive;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M55.06 One part of a tax: a day, a sum (encrypted) and the entry it was paid with. Written by Support\Taxes and Support\TaxNews only. Added by hand (batch 34). */
class RentTaxPart extends Model
{
    use BelongsToBusiness;
    use EncryptsSensitive;
    use HasUuids;

    protected $table = 'rent_tax_parts';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['no' => 'integer', 'due_on' => 'date:Y-m-d', 'told_first_at' => 'datetime', 'told_second_at' => 'datetime', 'told_late_at' => 'datetime'];
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(RentTax::class, 'tax_id')->withoutGlobalScope('business');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('business');
    }

    /** The sum on the paper of the office, in paisa. */
    public function paisa(): ?int
    {
        $sum = ((array) json_decode((string) $this->data, true))['paisa'] ?? null;

        return $sum === null ? null : (int) $sum;
    }

    /** Paid while its entry stands in the books, from whatever page it was taken back. */
    public function isPaid(): bool
    {
        return $this->voucher?->isPosted() === true;
    }

    public function isLate(): bool
    {
        return ! $this->isPaid() && $this->due_on !== null && $this->due_on->toDateString() < RentSettings::today();
    }

    /** paid, late, soon (within the first notice) or open. */
    public function state(): string
    {
        return match (true) {
            $this->isPaid() => 'paid',
            $this->isLate() => 'late',
            $this->due_on !== null && RentSettings::today() >= $this->due_on->copy()->subDays(15)->toDateString() => 'soon',
            default => 'open',
        };
    }

    public function label(): string
    {
        return (string) __('rent_taxes.part_n', ['n' => Display::number($this->no)]);
    }
}
