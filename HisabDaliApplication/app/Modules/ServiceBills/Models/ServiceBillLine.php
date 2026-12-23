<?php

namespace App\Modules\ServiceBills\Models;

use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M81.09 One line of a bill. Added by hand (batch 23). */
class ServiceBillLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $table = 'service_bill_lines';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'unit_paisa' => 'integer', 'amount_paisa' => 'integer', 'position' => 'integer'];
    }

    public function bill(): BelongsTo
    {
        return $this->belongsTo(ServiceBill::class, 'service_bill_id');
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' && filled($this->name_en) ? (string) $this->name_en : (string) $this->name_bn;
    }

    /** "১.৫ মিটার", "২ ঘণ্টা", "২ টি"; nothing for one of a thing without a unit. */
    public function qtyLabel(): string
    {
        $unit = $this->unit === 'hour' ? (string) __('service_bill.hour') : (string) $this->unit;

        return $unit === '' && (float) $this->qty === 1.0 ? '' : trim(Display::quantity($this->qty).' '.$unit);
    }

    /** @param list<array<string, mixed>> $lines of BillFigures, not saved @return list<self> for a preview */
    public static function shown(array $lines): array
    {
        return array_map(fn (array $l) => (new self)->forceFill($l), $lines);
    }
}
