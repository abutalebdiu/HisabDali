<?php

namespace App\Modules\Warranties\Support;

use App\Models\Business;
use App\Modules\Serials\Support\Serials;
use App\Modules\Warranties\Models\Warranty;
use App\Support\Access\Access;
use App\Support\BanglaInput;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** M63.02 "Is there a warranty?": by the number of the piece, the memo, or the customer (for who may see sales). Added by hand (batch 38). */
final class WarrantyList
{
    public const TABS = ['runs', 'soon', 'ended', 'void'];

    /** @param array{q: string, tab: string} $f @return Builder<Warranty> */
    public static function filtered(Business $b, array $f): Builder
    {
        $today = Warranties::today();
        $words = trim($f['q']);
        $number = Serials::clean($words);
        $like = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($words)), '%_\\').'%';

        return Warranty::query()->withoutGlobalScope('business')->where('warranties.business_id', $b->getKey())->with(['item', 'unit', 'sale.party', 'center'])
            ->when($f['tab'] === 'runs', fn ($q) => $q->where('state', Warranty::ACTIVE)->where('ends_on', '>=', $today))
            ->when($f['tab'] === 'soon', fn ($q) => $q->where('state', Warranty::ACTIVE)->whereBetween('ends_on', [$today, CarbonImmutable::parse($today)->addDays(30)->toDateString()]))
            ->when($f['tab'] === 'ended', fn ($q) => $q->where('state', Warranty::ACTIVE)->where('ends_on', '<', $today))
            ->when($f['tab'] === 'void', fn ($q) => $q->where('state', Warranty::VOID))
            ->when($words !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereHas('unit', fn ($u) => $u->withoutGlobalScope('business')->where('number', 'like', '%'.$number.'%')->orWhere('number2', 'like', '%'.$number.'%'))
                // The number a piece had when it was sold.
                ->orWhereIn('serial_unit_id', \Illuminate\Support\Facades\DB::table('serial_moves')->where('business_id', $b->getKey())->where('kind', 'number')->where('number', 'like', '%'.$number.'%')->select('serial_unit_id'))
                ->orWhereHas('sale', fn ($s) => $s->withoutGlobalScope('business')->whereRaw('lower(number) like ?', [$like])
                    ->when(Access::allows('core.sales.sale.view'), fn ($x) => $x->orWhereHas('party', fn ($p) => $p->withoutGlobalScope('business')->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%']))))
                ->orWhereHas('item', fn ($i) => $i->withoutGlobalScope('business')->whereRaw('lower(name) like ?', ['%'.addcslashes(mb_strtolower($words), '%_\\').'%']))))
            ->orderByDesc('starts_on')->orderByDesc('warranties.created_at')->orderBy('warranties.id');
    }
}
