<?php

namespace App\Modules\DiagReferrers\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Modules\DiagTests\Models\DiagTest;
use App\Modules\Ledger\Support\Money;
use App\Support\Display;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M77.03 What was agreed with referring doctors from a day on. Support\ReferralRates is the only writer. Added by hand (batch 45). */
class DiagReferrerRate extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    protected $table = 'diag_referrer_rates';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['permyriad' => 'integer', 'each_paisa' => 'integer', 'starts_on' => 'date:Y-m-d'];
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(DiagReferrer::class, 'referrer_id')->withoutGlobalScope('business');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(DiagTest::class, 'test_id')->withoutGlobalScope('business');
    }

    /** "১০%" or "প্রতি টেস্ট ৳৫০.০০". */
    public function rateLabel(): string
    {
        return $this->permyriad !== null
            ? Display::number(rtrim(rtrim(number_format($this->permyriad / 100, 2, '.', ''), '0'), '.')).'%'
            : (string) __('diag_referrers.rates.each', ['sum' => Money::show((int) $this->each_paisa)]);
    }

    /** For which tests. */
    public function forLabel(): string
    {
        return $this->test_id !== null ? (string) $this->test?->name : ($this->test_kind !== null ? (string) __('diag_tests.options.kind.'.$this->test_kind) : (string) __('diag_referrers.rates.all_tests'));
    }

    public function auditType(): string
    {
        return 'diag_referrer_rate';
    }

    public function auditLabel(): string
    {
        return $this->starts_on->toDateString();
    }
}
