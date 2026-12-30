<?php

namespace App\Modules\FishDaily\Support;

use App\Models\Business;
use App\Models\Voucher;
use App\Models\VoucherLine;
use App\Modules\IncomeExpense\Support\CategoryVouchers;
use App\Modules\Livestock\Models\LivestockBatch;
use App\Modules\Livestock\Support\Heads;
use App\Modules\Livestock\Support\Records;
use App\Modules\Livestock\Support\Units;
use App\Modules\MosqueCosts\Support\Costs as Headings;
use App\Modules\Vouchers\Support\VoucherAccess;
use App\Modules\Vouchers\Support\Vouchers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M85.03 Other costs of the ponds: the pump, a guard, the net, a day of
 * labour. Each is one ordinary expense with a line for each pond, on its
 * cycle (also one that is over, for one of its days: batch 48) or, without
 * fish, on the pond itself, said to be for a cycle or not (BeforeFish);
 * vouchers.meta "fish_cost" says which button it was. Nothing is kept beside
 * the voucher, so one taken back on another page is out of here too. Added by
 * hand (batch 47).
 */
final class PondCosts
{
    /** Button => the headings it writes on, the first one the business has. */
    public const KINDS = ['power' => ['5180', '5290'], 'guard' => ['5140', '5290'], 'net' => ['5150', '5290'], 'labour' => ['5140', '5290'], 'repair' => ['5190', '5290'], 'water' => ['5130', '5290'], 'other' => ['5290']];

    /**
     * $data: form_key, done_on, kind, words, cost_paisa, ponds (ids), how
     * (size|alike), pay (now|due), payment_account_id, party_id, of_cycle
     * (Ponds::target).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws FishDailyException ponds, no_size, cost, party, heading, and those of Vouchers
     */
    public static function write(Business $business, array $data, string $userId): Voucher
    {
        return DB::transaction(function () use ($business, $data, $userId) {
            $ponds = Ponds::pick($business, (array) $data['ponds']);
            $total = (int) $data['cost_paisa'];
            $due = $data['pay'] === 'due';
            $total >= $ponds->count() || throw new FishDailyException('cost', [], 'cost');
            ! $due || filled($data['party_id'] ?? null) || throw new FishDailyException('party', [], 'party_id');
            $heading = Headings::firstOf($business, self::KINDS[$data['kind']], []) ?? throw new FishDailyException('heading', [], 'kind');
            $said = trim(__('fish_daily.costs.kinds.'.$data['kind'], [], 'bn').(filled($data['words'] ?? null) ? ': '.$data['words'] : ''));
            $parts = Records::split($total, array_values(Ponds::shares($ponds, (string) ($data['how'] ?? 'alike'))));
            $lines = [];
            $to = Ponds::targets($ponds, (string) $data['done_on'], ($data['of_cycle'] ?? null) ?: null);
            $for = $to->filter(fn (object $t) => $t->for !== null)->sortKeys();
            // The ponds before the voucher, as everywhere.
            $for->each(fn (object $t) => Heads::lock($t->for->unit));

            foreach ($ponds->values() as $i => $pond) {
                $of = $to[$pond->id]->of;
                $parts[$i] <= 0 || $lines[] = ['account_id' => $heading, 'amount_paisa' => $parts[$i], 'description' => mb_substr($pond->name.': '.$said, 0, 200)] + Units::dims($pond->unit, $of instanceof LivestockBatch ? $of : null);
            }

            $voucher = CategoryVouchers::record($business, 'expense', [
                'client_uuid' => strtolower((string) $data['form_key']), 'voucher_date' => $data['done_on'], 'party_id' => ($data['party_id'] ?? null) ?: null, 'notes' => mb_substr($said, 0, 500), 'lines' => $lines, 'herd' => count($lines), 'fish_cost' => array_filter(['kind' => $data['kind'], 'words' => filled($data['words'] ?? null) ? (string) $data['words'] : null, 'ponds' => $ponds->count()]),
                'payments' => $due ? [] : [['account_id' => (string) ($data['payment_account_id'] ?? ''), 'amount_paisa' => $total]],
            ], $userId);
            $for->each(fn (object $t) => BeforeFish::say($t->for, [], [(string) $voucher->getKey()], $userId));

            return $voucher;
        });
    }

    /** @throws FishDailyException gone, and those of Vouchers */
    public static function undo(Voucher $voucher, string $reason, string $userId): void
    {
        VoucherAccess::assertMayTakeBack();
        $voucher->isPosted() || throw new FishDailyException('gone', [], 'reason');
        Vouchers::reverse($voucher, $reason, $userId);
    }

    /** "বিদ্যুৎ বা তেল: পাম্প" in the language of the page. */
    public static function said(string $kind, ?string $words): string
    {
        return implode(': ', array_filter([(string) __('fish_daily.costs.kinds.'.(isset(self::KINDS[$kind]) ? $kind : 'other')), (string) $words]));
    }

    /** One written on this page, or 404. */
    public static function find(Business $business, string $id): Voucher
    {
        return (Str::isUuid($id) ? self::query($business)->find($id) : null) ?? abort(404);
    }

    /** What stands between two days, the newest first. @return Collection<int, Voucher> with lines and party */
    public static function list(Business $business, string $from, string $to): Collection
    {
        return self::query($business)->where('status', Voucher::POSTED)->whereBetween('voucher_date', [$from, $to])->with(['lines', 'party'])->orderByDesc('voucher_date')->orderByDesc('created_at')->limit((int) FishDailySettings::get('list_max'))->get();
    }

    /**
     * Each pond's part of these costs that stand.
     *
     * @param  callable(\Illuminate\Database\Query\Builder): mixed  $where
     * @return Collection<int, object{voucher_id: string, day: string, kind: string, words: ?string, operation_id: ?string, asset_id: ?string, paisa: int}>
     */
    public static function parts(Business $business, callable $where): Collection
    {
        return DB::table('voucher_lines as l')->join('vouchers as v', 'v.id', '=', 'l.voucher_id')->where('v.business_id', $business->getKey())->where('v.voucher_type', 'expense')->where('v.status', Voucher::POSTED)->whereNotNull('v.meta->fish_cost->kind')->where('l.line_kind', VoucherLine::ACCOUNT)
            ->tap(fn ($q) => $where($q))->orderBy('v.voucher_date')->orderBy('v.created_at')->orderBy('l.id')->selectRaw("v.id as voucher_id, v.voucher_date as day, v.meta->'fish_cost'->>'kind' as kind, v.meta->'fish_cost'->>'words' as words, coalesce(l.operation_id, v.operation_id) as operation_id, coalesce(l.asset_id, v.asset_id) as asset_id, l.amount_paisa as paisa")->get()
            ->each(function (object $r) {
                $r->day = substr((string) $r->day, 0, 10);
                $r->paisa = (int) $r->paisa;
            });
    }

    /** @return Builder<Voucher> */
    private static function query(Business $business): Builder
    {
        return Voucher::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('voucher_type', 'expense')->whereNotNull('meta->fish_cost->kind');
    }
}
