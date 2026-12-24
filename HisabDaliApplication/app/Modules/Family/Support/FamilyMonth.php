<?php

namespace App\Modules\Family\Support;

use App\Models\Business;
use App\Models\User;
use App\Modules\Home\Support\Home;
use App\Modules\Ledger\Support\Money;
use App\Modules\Reports\Support\ReportExport;
use App\Modules\Reports\Support\ReportPeriod;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Symfony\Component\HttpFoundation\Response;

/**
 * M53.02 One month of the costs of a family, as far as its reader may see:
 * for the page, on paper and as an Excel file. Added by hand (batch 32).
 */
final class FamilyMonth
{
    /** @return array<string, mixed> */
    public static function of(Business $business, FamilyRights $rights, string $month, ?string $only): array
    {
        [$from, $until] = self::days($month);
        $sums = FamilyBook::byMember($business, $rights, $from, $until);
        $given = FamilyBook::given($business, $rights, $from, $until);

        return [
            'month' => $month, 'only' => $only, 'rows' => FamilyBook::costs($business, $rights, $from, $until, $only), 'sums' => $sums, 'total' => array_sum($sums), 'heads' => FamilyBook::byHeading($business, $rights, $from, $until, $only),
            'given' => $given, 'gifts' => FamilyBook::gifts($business, $rights, $from, $until), 'shares' => FamilyBook::shares($business, $rights, $from, $until), 'names' => self::names($business, $rights),
        ] + self::around($month);
    }

    /** @return array{0: string, 1: string} first and last day */
    public static function days(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }

    /** @return array{label: string, before: string, after: ?string} */
    public static function around(string $month): array
    {
        $first = CarbonImmutable::parse($month.'-01');
        $after = $first->addMonth()->format('Y-m');

        return ['label' => (string) __('family.months.'.$first->month).' '.Display::digits($first->format('Y')), 'before' => $first->subMonth()->format('Y-m'), 'after' => $after <= substr(Family::today(), 0, 7) ? $after : null];
    }

    /** Names the reader may read: of everybody, or the own alone. @return array<string, string> member => name */
    public static function names(Business $business, ?FamilyRights $rights = null): array
    {
        if ($rights !== null && ! $rights->seesAll()) {
            return $rights->memberId() === null ? [] : [$rights->memberId() => (string) __('family.costs.mine')];
        }

        return Members::query($business)->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(string) $id => (string) $name])->all();
    }

    /** Has this person an own book beside that of the family? */
    public static function ownBook(Business $business, User $user): ?string
    {
        return Business::query()->where('owner_id', $user->getKey())->where('type', Home::PERSONAL)->where('status', 'active')->whereKeyNot($business->getKey())->orderBy('created_at')->value('name');
    }

    public static function file(Business $business, User $user, FamilyRights $rights, string $month, ?string $only, string $format): Response
    {
        $made = self::of($business, $rights, $month, $only);
        [$from, $until] = self::days($month);
        $who = fn (?string $id): string => $id === null ? (string) __('family.costs.common') : ($made['names'][$id] ?? '');
        $keys = ['day', 'heads', 'words', 'whose', ...($rights->seesAll() ? ['paid_by'] : []), 'sum'];
        $rows = array_map(fn (array $r) => ['day' => Display::date($r['day']), 'heads' => $r['heads'], 'words' => (string) $r['words'], 'whose' => $who($r['member_id']),
            'paid_by' => $r['paid_by'] === null ? (string) __('family.costs.from_purse') : ($made['names'][$r['paid_by']] ?? ''), 'sum' => Money::show($r['paisa'])], $made['rows']);
        $title = (string) __('family.costs.paper', ['month' => $made['label']]);
        $filters = $only === null ? [] : [(string) __('family.fields.family_for') => $who($only === FamilyCosts::COMMON ? null : $only)];
        $doc = ['business' => $business, 'user' => $user, 'title' => $title, 'period' => ReportPeriod::make('custom', $from, min($until, Family::today())), 'filters' => $filters, 'money' => true,
            'columns' => array_map(fn (string $k) => ['key' => $k, 'label' => (string) __('family.columns.'.$k)] + ($k === 'sum' ? ['money' => true, 'align' => 'right'] : []), $keys), 'rows' => $rows,
            'totals' => ['day' => (string) __('family.costs.total'), 'sum' => Money::show(array_sum(array_column($made['rows'], 'paisa')))]];

        Audit::record('home.family.cost.exported', $business, summary: __('family.audit.exported', ['format' => strtoupper($format)], 'bn'), meta: ['rows' => count($rows), 'format' => $format, 'month' => $month, 'sees' => $rights->sees], business: $business);

        return $format === 'xlsx' ? ReportExport::excel($doc, 'family_costs_'.$month.'.xlsx') : response()->view('reports::print', $doc);
    }
}
