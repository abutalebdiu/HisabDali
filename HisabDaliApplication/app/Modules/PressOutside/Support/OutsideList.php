<?php

namespace App\Modules\PressOutside\Support;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\PressOutside\Models\PressOutsideWork;
use App\Modules\PressRates\Support\PressSettings;
use App\Support\BanglaInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** M46.05 Lists of work given outside. Reads only. Added by hand (batch 29). */
final class OutsideList
{
    /** Still there, back and not billed, all that is over, everything. */
    public const TABS = ['out', 'to_bill', 'done', 'all'];

    /** @return Builder<PressOutsideWork> with what a row on the list shows; what is late first */
    public static function of(Business $business, string $tab, string $words = '', ?string $party = null): Builder
    {
        $query = Outside::query($business)->with(['party', 'rows.job', 'rows.backs']);
        $party !== null && $query->where('party_id', $party);

        if ($words !== '') {
            $words = trim((string) BanglaInput::digits($words));
            $like = '%'.addcslashes(mb_strtolower($words), '\\%_').'%';
            $query->where(fn ($q) => $q->whereHas('party', fn ($p) => $p->whereRaw('lower(name) like ?', [$like]))->orWhereHas('rows', fn ($r) => $r->whereRaw('lower(what) like ?', [$like])->orWhereHas('job', fn ($j) => $j->whereRaw('lower(name) like ?', [$like])))
                ->when(preg_match('/^\d{1,9}$/', $words) === 1, fn ($w) => $w->orWhere('no', (int) $words)));
        }

        return match ($tab) {
            // A day in the past first, then the next one, then those without a day.
            'out' => $query->where('state', PressOutsideWork::OUT)->orderByRaw('due_on asc nulls last')->orderBy('no'),
            'to_bill' => $query->whereIn('state', [PressOutsideWork::BACK, PressOutsideWork::CLOSED])->whereHas('rows', fn ($r) => $r->whereDoesntHave('billRow'))->orderBy('no'),
            'done' => $query->where('state', '<>', PressOutsideWork::OUT)->orderByDesc('no'),
            default => $query->orderByDesc('no'),
        };
    }

    public static function late(Business $business): int
    {
        return Outside::query($business)->where('state', PressOutsideWork::OUT)->where('due_on', '<', PressSettings::today())->count();
    }

    /** Who was ever given work. @return array<string, string> */
    public static function suppliers(Business $business): array
    {
        return Party::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->whereIn('id', Outside::query($business)->select('party_id'))->orderBy('name')->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    /** @return Collection<int, object> party_id, name, still_out (papers), to_bill (rows that came back, not billed) */
    public static function bySupplier(Business $business): Collection
    {
        return DB::table('press_outside_works as w')->join('parties as p', 'p.id', '=', 'w.party_id')->join('press_outside_rows as r', 'r.work_id', '=', 'w.id')->leftJoin('press_outside_bill_rows as b', fn ($j) => $j->on('b.row_id', '=', 'r.id')->where('b.live', true))
            ->where('w.business_id', $business->getKey())->where('w.state', '<>', PressOutsideWork::CANCELLED)->groupBy('w.party_id', 'p.name')->orderBy('p.name')
            ->selectRaw("w.party_id, p.name, count(distinct w.id) filter (where w.state = 'out') as still_out, count(r.id) filter (where b.id is null) as to_bill")->get();
    }
}
