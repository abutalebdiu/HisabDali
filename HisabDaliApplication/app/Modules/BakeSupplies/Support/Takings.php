<?php

namespace App\Modules\BakeSupplies\Support;

use App\Models\Business;
use App\Modules\BakeSupplies\Models\BakeOutlet;
use App\Modules\Ledger\Support\Money;
use App\Modules\Sales\Support\SalesBook;
use App\Modules\Sales\Support\SalesService;
use App\Support\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** M67.04 "What I got today": an ordinary collection for each shop that paid, all or none, once for a form; the oldest bills are paid first, as on the common page. Added by hand (batch 40). */
final class Takings
{
    /**
     * $data: form_key, day, account_id, paid (outlet id => taka).
     *
     * @param  array<string, mixed>  $data
     * @return int shops that paid; 0 for a form that was here before
     *
     * @throws SupplyException no_money, paid_over, goods; \App\Modules\Sales\Support\SalesException
     */
    public static function save(Business $b, array $data, string $userId): int
    {
        return DB::transaction(function () use ($b, $data, $userId) {
            $paid = array_filter(array_map(fn (mixed $t) => filled($t) ? Money::toPaisa((string) $t) : 0, (array) $data['paid']));
            $paid === [] && throw new SupplyException('no_money', [], 'paid');
            // The shops first and then the business, in the order of the round (Supplies): a stop that is saved in the same moment waits, and does not wait for this.
            $shops = Outlets::query($b)->where('kind', BakeOutlet::SHOP)->whereIn('id', array_filter(array_map(strval(...), array_keys($paid)), Str::isUuid(...)))->with('party')->orderBy('id')->lockForUpdate()->get();
            Business::query()->whereKey($b->getKey())->lockForUpdate()->first();

            if (DB::table('bake_takings')->where('business_id', $b->getKey())->where('form_key', $data['form_key'])->exists()) {
                return 0;
            }

            $shops->count() === count($paid) || throw new SupplyException('outlet', [], 'paid');
            $id = (string) Str::uuid7();
            DB::table('bake_takings')->insert(['id' => $id, 'business_id' => $b->getKey(), 'day' => $data['day'], 'form_key' => $data['form_key'], 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

            $dues = SupplyBook::dues($b, $shops);

            foreach ($shops as $o) {
                $sum = $paid[(string) $o->getKey()];
                $owed = $dues[(string) $o->getKey()]['ask'];
                $sum > $owed && throw new SupplyException('paid_over', ['name' => $o->label(), 'sum' => Money::show($owed)], 'paid.'.$o->getKey());
                SalesService::createCollection($b, ['party_id' => (string) $o->party_id, 'voucher_date' => $data['day'], 'payments' => [['account_id' => ($data['account_id'] ?? null) ?: SalesBook::cashAccountId($b), 'amount' => Money::toTaka($sum)]], 'meta' => ['bake_taking_id' => $id]], $userId);
            }

            Audit::record('commerce.bakery.supply.taken', $b, summary: (string) __('bake_supplies.audit.taken', ['n' => $shops->count()], 'bn'), meta: ['shops' => $shops->count(), 'day' => $data['day']], business: $b);

            return $shops->count();
        });
    }
}
