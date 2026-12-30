<?php

namespace App\Modules\GarageMechanics\Support;

use App\Models\Business;
use App\Modules\Budgets\Support\Months;
use App\Modules\GarageMechanics\Models\GarageCommission;
use App\Modules\GarageMechanics\Models\GarageMechanic;
use App\Modules\WorkWages\Models\WorkEntry;
use App\Modules\WorkWages\Models\WorkWagePayment;
use App\Modules\WorkWages\Models\WorkWageRun;
use App\Modules\WorkWages\Support\Trades;
use App\Modules\WorkWages\Support\WageBook;
use Illuminate\Support\Collection;

/** M84.04 One mechanic in one month: what he did, what it gave, and what the books of wages say. For his page in the office and for his own. Reads only. Added by hand (batch 47). */
final class MechanicMonth
{
    /**
     * @return array{rows: Collection<int, GarageCommission>, more: int, jobs: int, works: int, labour: int, paisa: int, loose: int, waiting: int, books: ?array{reckoned: int, paid: int, owed: int, back: int}} by the day of the bill, the newest first; books: null while nobody pays him through them
     */
    public static function of(Business $business, GarageMechanic $mechanic, string $month): array
    {
        [$from, $to] = [Months::first($month), Months::last($month)];
        $sum = Commission::byMechanic($business, $from, $to, (string) $mechanic->getKey())[(string) $mechanic->getKey()] ?? null;
        $most = (int) MechanicSettings::get('rows_max');
        $rows = GarageCommission::query()->withoutGlobalScope('business')->standing()->where('mechanic_id', $mechanic->getKey())->whereBetween('bill_on', [$from, $to])->with(['job.vehicle', 'rule', 'entry:id,run_id'])->orderByDesc('bill_on')->orderByDesc('job_id')->orderBy('created_at')->orderBy('id')->limit($most)->get();

        return ['rows' => $rows, 'more' => max(0, ($sum['works'] ?? 0) - $most), 'jobs' => $sum['jobs'] ?? 0, 'works' => $sum['works'] ?? 0, 'labour' => $sum['labour_paisa'] ?? 0, 'paisa' => $sum['commission_paisa'] ?? 0, 'loose' => $sum['loose_paisa'] ?? 0, 'waiting' => $sum['waiting'] ?? 0, 'books' => self::books($business, $mechanic, $from, $to)];
    }

    /** @return array{reckoned: int, paid: int, owed: int, back: int}|null */
    private static function books(Business $business, GarageMechanic $mechanic, string $from, string $to): ?array
    {
        if ($mechanic->party_id === null) {
            return null;
        }

        [$id, $party] = [(string) $business->getKey(), (string) $mechanic->party_id];

        return [
            'reckoned' => (int) WorkWageRun::query()->withoutGlobalScope('business')->standing()->where('business_id', $id)->where('trade', Trades::GARAGE)->where('party_id', $party)->whereBetween('to_on', [$from, $to])->sum('total_paisa'),
            'paid' => (int) WorkWagePayment::query()->withoutGlobalScope('business')->where('business_id', $id)->where('trade', Trades::GARAGE)->where('party_id', $party)->whereBetween('paid_on', [$from, $to])->with('voucher')->get()->filter(fn (WorkWagePayment $p) => $p->stands())->sum('amount_paisa'),
            'owed' => WageBook::owedTo($id, Trades::GARAGE, $party),
            // Commission of work that was given back, which the next reckonings set off (batch 51).
            'back' => max(0, -(int) WorkEntry::query()->withoutGlobalScope('business')->standing()->where('business_id', $id)->where('party_id', $party)->where('source_type', WorkEntry::BACK)->whereNull('run_id')->sum('amount_paisa')),
        ];
    }
}
