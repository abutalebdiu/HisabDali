<?php

namespace App\Modules\QrCodes\Support;

use App\Models\Activity;
use App\Models\Business;
use App\Models\Operation;
use App\Modules\Harvests\Models\Harvest;
use App\Modules\InputUse\Support\InputUses;
use App\Modules\Lots\Models\Lot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * M35.03 Where a lot came from, as LotTrail found it: the first lot, its
 * harvest and crop cycle, and what may be told about it. $may holds only
 * what every business on the way agreed to show. Added by hand (batch 18).
 */
final class LotOrigin
{
    /**
     * @param  array<string, bool>  $may  field => may be shown
     * @param  bool  $bought  the goods came from another business on HisabDali
     * @param  int  $splits  how often a part was taken out of a bigger lot
     * @param  string|null  $stopped  why nothing older is known: outside, mixed, not_agreed
     */
    public function __construct(
        public readonly Lot $lot,
        public readonly array $may,
        public readonly bool $bought,
        public readonly int $splits,
        public readonly ?string $stopped,
        public readonly ?string $grade,
    ) {}

    public function harvest(): ?Harvest
    {
        return $this->stopped !== null ? null : once(fn () => Harvest::withoutGlobalScope('business')->where('business_id', $this->lot->business_id)
            ->whereKey($this->lot->source_ref_id)->where('status', Harvest::POSTED)->first());
    }

    public function cycle(): ?Operation
    {
        $id = $this->harvest()?->operation_id;

        return $id === null ? null : once(fn () => Operation::withoutGlobalScope('business')->withTrashed()->with([
            'crop', 'variety',
            'asset' => fn ($q) => $q->withoutGlobalScope('business')->with(['union', 'upazila', 'district']),
        ])->find($id));
    }

    public function farm(): ?Business
    {
        return $this->stopped !== null ? null : once(fn () => Business::query()->find($this->lot->business_id));
    }

    /** "ইউনিয়ন, উপজেলা, জেলা": the plot's when it has them, else the farm's; never the village, the plot or a point on the map. */
    public function area(): string
    {
        $plot = $this->cycle()?->asset;
        $parts = $plot === null ? [] : array_filter([$plot->union?->label(), $plot->upazila?->label(), $plot->district?->label()]);
        $farm = $this->farm();

        return $parts !== [] ? implode(', ', $parts) : ($farm === null ? '' : QrPage::area($farm));
    }

    /**
     * Whole days from the last pesticide the farm wrote for this crop to the
     * harvest; null when it wrote none. A pesticide after the harvest (for
     * the next picking) does not count.
     */
    public function pesticideDays(): ?int
    {
        $harvest = $this->harvest();

        if ($harvest === null) {
            return null;
        }

        $day = $harvest->harvested_on->format('Y-m-d');
        $last = Activity::withoutGlobalScope('business')->where('business_id', $this->lot->business_id)->where('operation_id', $harvest->operation_id)
            ->where('status', Activity::DONE)->where('done_on', '<=', $day)
            ->where(function ($q) {
                $q->where('activity_type', 'pesticide');
                // A pesticide taken from stock in some other work counts too.
                if (InputUses::ready()) {
                    $q->orWhereIn('input_voucher_id', DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->join('items as i', 'i.id', '=', 'l.item_id')
                        ->join('product_categories as c', 'c.id', '=', 'i.category_id')->where('v.status', 'posted')->where('v.business_id', $this->lot->business_id)
                        ->whereIn('c.key', (array) QrSettings::get('pesticide_categories'))->select('l.voucher_id'));
                }
            })->max('done_on');

        return $last === null ? null : (int) CarbonImmutable::parse(substr((string) $last, 0, 10))->diffInDays(CarbonImmutable::parse($day));
    }
}
