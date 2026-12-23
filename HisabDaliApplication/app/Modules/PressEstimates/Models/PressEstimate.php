<?php

namespace App\Modules\PressEstimates\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Parties\Models\Party;
use App\Modules\PressEstimates\Support\PressSpec;
use App\Modules\Quotations\Models\Quotation;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M46.02 The cost and the price of a printing job, for one to three
 * quantities. Written by App\Modules\PressEstimates\Support\Estimates.
 * "result" holds costs: pages show those only with
 * service.press.estimate.cost. Added by hand (batch 28).
 */
class PressEstimate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const KINDS = ['card', 'leaflet', 'poster', 'book', 'memo', 'packet', 'sticker', 'other'];

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['serial' => 'integer', 'quoted_line' => 'integer', 'data' => 'array', 'rates' => 'array', 'result' => 'array', 'quoted_options' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class)->withoutGlobalScope('business');
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class)->withoutGlobalScope('business');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** "হিসাব ১২" */
    public function number(): string
    {
        return (string) __('press_estimates.number', ['n' => Display::number($this->serial)]);
    }

    public function customer(): ?string
    {
        return $this->party?->name ?? $this->customer_name;
    }

    /** Quantities with their prices, no cost: what everybody with the page may see. @return list<array{qty: int, price: int, vat: int}> */
    public function prices(): array
    {
        return array_map(fn (array $o) => ['qty' => (int) $o['qty'], 'price' => (int) $o['price'], 'vat' => (int) ($o['vat'] ?? 0)], array_values((array) ($this->result['options'] ?? [])));
    }

    /** The quotation that stands: one that was cancelled or refused no longer does. */
    public function liveQuotation(): ?Quotation
    {
        $q = $this->quotation;

        return $q === null || in_array($q->status, [Quotation::CANCELLED, Quotation::REJECTED], true) ? null : $q;
    }

    public function spec(): PressSpec
    {
        return new PressSpec($this->kind, (array) $this->data, (array) $this->rates);
    }

    /** Audit log subject type. */
    public function auditType(): string
    {
        return 'press_estimate';
    }

    public function auditLabel(): string
    {
        return $this->number();
    }
}
