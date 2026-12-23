<?php

namespace App\Modules\Commission\Models;

use App\Models\Business;
use App\Support\Casts\JsonObject;
use App\Support\Display;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/** M18.12 A seller's commission of one month. Made only by CommissionInvoices. Added by hand (batch 14). */
class CommissionInvoice extends Model
{
    use HasUuids;

    protected $table = 'commission_invoices';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'period' => 'date:Y-m-d', 'issued_on' => 'date:Y-m-d', 'due_on' => 'date:Y-m-d', 'orders' => 'integer', 'sales_paisa' => 'integer',
            'commission_paisa' => 'integer', 'vat_paisa' => 'integer', 'tax_paisa' => 'integer', 'other_paisa' => 'integer', 'fees_paisa' => 'integer', 'jobs' => 'integer', 'jobs_paisa' => 'integer', 'total_paisa' => 'integer', 'unpaid_paisa' => 'integer',
            'paid_at' => 'datetime', 'reminded_at' => 'datetime', 'issuer' => JsonObject::class, 'seller' => JsonObject::class,
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function entries(): BelongsToMany
    {
        return $this->belongsToMany(SellerLedgerEntry::class, 'commission_invoice_lines', 'commission_invoice_id', 'seller_ledger_entry_id')->orderBy('entry_no');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(number) like ?', [$like])
            ->orWhereHas('business', fn (Builder $b) => $b->whereRaw('lower(name) like ?', [$like])));
    }

    /** paid, open or overdue. */
    public function state(): string
    {
        return match (true) {
            $this->unpaid_paisa === 0 => 'paid',
            $this->due_on->toDateString() < Carbon::now('Asia/Dhaka')->toDateString() => 'overdue',
            default => 'open',
        };
    }

    /** "ডিসেম্বর ২০২৬". */
    public function month(?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return __('seller_dues.months', [], $locale)[$this->period->month - 1].' '.($locale === 'en' ? $this->period->format('Y') : Display::digits($this->period->format('Y')));
    }

    public function auditType(): string
    {
        return 'commission_invoice';
    }

    public function auditLabel(): string
    {
        return (string) $this->number;
    }
}
