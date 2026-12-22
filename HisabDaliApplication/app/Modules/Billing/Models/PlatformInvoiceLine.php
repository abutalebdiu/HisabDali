<?php

namespace App\Modules\Billing\Models;

use App\Models\Business;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M32.03 One line of a platform invoice: the plan fee of one business for a
 * period, a module with its own price (M32.11), or an add-on it used (M32.02). Added by hand; written once with
 * the invoice by App\Modules\Billing\Support\PlatformInvoices.
 */
class PlatformInvoiceLine extends Model
{
    use HasUuids;

    public const PLAN = 'plan';

    public const METER = 'meter';

    /** M32.11 a module with a price of its own. */
    public const MODULE = 'module';

    protected $table = 'platform_invoice_lines';

    protected $fillable = [];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'term_months' => 'integer',
            'discounts' => 'array',
            'quantity' => 'float',
            'unit_price_paisa' => 'integer',
            'gross_paisa' => 'integer',
            'discount_percent' => 'float',
            'discount_paisa' => 'integer',
            'amount_paisa' => 'integer',
            'sort' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(PlatformInvoice::class, 'invoice_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function isPlan(): bool
    {
        return $this->kind === self::PLAN;
    }

    public function isModule(): bool
    {
        return $this->kind === self::MODULE;
    }

    /** "১২ মাস একসাথে, একাধিক ব্যবসা ১০%": what the discount is made of. */
    public function discountText(): string
    {
        return implode(', ', array_map(fn (array $p) => $p['kind'] === 'term'
            ? __('platform_invoices.line.term', ['months' => Display::number((string) $p['months'])])
            : __('platform_invoices.line.multi', ['percent' => Display::quantity($p['percent'])]), (array) $this->discounts));
    }

    /** The plan's or add-on's name in the page language, as it was that day. */
    public function label(): string
    {
        return (string) (app()->getLocale() === 'en' ? $this->name_en : $this->name_bn);
    }

    public function amountText(): string
    {
        return Money::show((int) $this->amount_paisa);
    }
}
