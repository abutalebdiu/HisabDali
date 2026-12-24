<?php

namespace App\Modules\HomeMoney\Support;

use App\Models\Account;
use App\Models\Business;
use App\Models\VoucherLine;
use App\Modules\IncomeExpense\Support\IncomeExpenseSettings;
use App\Modules\Ledger\Support\LedgerReport;
use App\Modules\Ledger\Support\OwnAccounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M52.01 The headings a home writes under: as big tiles those used most in
 * the last days, everything else behind "more headings"; and an own heading
 * made on the spot. The partial home_money::partials.tiles draws them, for
 * the family's page too. Added by hand (batch 32).
 */
final class Tiles
{
    /** Every heading that can be picked, by id. @return Collection<string, Account> */
    public static function headings(Business $business, string $kind): Collection
    {
        return Account::withoutGlobalScope('business')->where('business_id', $business->getKey())->pickable()->headings($kind)
            ->whereNotIn('code', IncomeExpenseSettings::codes('not_offered.'.$kind))->get()->keyBy(fn (Account $a) => (string) $a->getKey());
    }

    /** @return array{first: list<array{id: string, label: string}>, more: list<array{id: string, label: string}>} */
    public static function of(Business $business, string $kind, ?string $keep = null): array
    {
        $all = self::headings($business, $kind);
        $since = CarbonImmutable::parse(LedgerReport::today())->subDays((int) HomeMoneySettings::get('tile_days'))->toDateString();

        $used = DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')
            ->where('v.business_id', $business->getKey())->where('v.status', 'posted')->where('v.voucher_type', $kind)->where('v.voucher_date', '>=', $since)
            ->where('l.line_kind', VoucherLine::ACCOUNT)->groupBy('l.account_id')->selectRaw('l.account_id, COUNT(*) AS n')->orderByDesc('n')->orderBy('l.account_id')->pluck('l.account_id')
            ->map(fn ($id) => (string) $id)->filter(fn (string $id) => $all->has($id))->all();

        $codes = $all->mapWithKeys(fn (Account $a, string $id) => [(string) $a->code => $id])->all();
        $start = array_values(array_filter(array_map(fn (string $code) => $codes[$code] ?? null, (array) HomeMoneySettings::get('start_tiles')[$kind])));
        $first = array_slice(array_values(array_unique([...$used, ...$start])), 0, (int) HomeMoneySettings::get('tiles'));

        // What was chosen a moment ago must be seen when the form comes back.
        if ($keep !== null && $all->has($keep) && ! in_array($keep, $first, true)) {
            array_unshift($first, $keep);
        }

        $row = fn (string $id) => ['id' => $id, 'label' => $all[$id]->label()];

        return ['first' => array_map($row, $first), 'more' => $all->keys()->diff($first)->map($row)->values()->all()];
    }

    /** The heading with this name, made when there is none yet. */
    public static function own(Business $business, string $kind, string $name, ?string $userId): Account
    {
        $name = Str::squish($name);
        $same = self::headings($business, $kind)->first(fn (Account $a) => in_array(mb_strtolower($name), [mb_strtolower((string) $a->name_bn), mb_strtolower((string) $a->name_en)], true));

        return $same ?? OwnAccounts::create($business, $kind, $name, null, $userId) ?? throw new HomeMoneyException('headings_full', field: 'new_heading');
    }
}
