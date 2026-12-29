<?php

namespace App\Modules\WorkWages\Support;

use App\Models\Business;
use App\Models\Operation;
use App\Modules\FactoryGoods\Models\FactoryGood;
use App\Modules\FactoryGoods\Support\FactoryBook;
use App\Modules\FurnitureGoods\Support\FurnitureBook;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M70.03, M71.03, M72.03 What work can be for: the open orders or seasons, the goods and the steps of a trade. Reads only. Added by hand (batch 42). */
final class Works
{
    /** Open orders (factory, furniture) or seasons (kiln), the newest first. @return array<string, string> operation id => label */
    public static function options(Business $business, string $trade): array
    {
        return Operation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->ofType(Trades::get($trade)['operation'])->whereIn('status', ['planned', 'active'])
            // A quotation is no order yet.
            ->when($trade === Trades::FURNITURE && Schema::hasTable('furniture_orders'), fn ($q) => $q->whereNotIn('id', DB::table('furniture_orders')->where('business_id', $business->getKey())->where('state', 'quote')->select('operation_id')))
            ->orderByDesc('starts_on')->orderByDesc('code')->limit(300)->get()->mapWithKeys(fn (Operation $o) => [(string) $o->getKey() => $o->optionLabel()])->all();
    }

    /** Of this trade and business, open or not? */
    public static function find(Business $business, string $trade, ?string $operationId): ?Operation
    {
        return $operationId === null ? null : Operation::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->ofType(Trades::get($trade)['operation'])->find($operationId);
    }

    /** Goods the trade makes. @return array<string, string> item id => name */
    public static function goods(Business $business, string $trade): array
    {
        return match ($trade) {
            Trades::FACTORY => FactoryBook::own($business)->mapWithKeys(fn (FactoryGood $g) => [(string) $g->item_id => (string) $g->item->name])->all(),
            Trades::FURNITURE => class_exists(FurnitureBook::class) ? FurnitureBook::options($business, ['made']) : [],
            default => [],
        };
    }

    /** Steps written before, to choose from; those of a kiln are fixed. @return array<string, string> as kept => label */
    public static function steps(Business $business, string $trade): array
    {
        if ($trade === Trades::BRICK) {
            return array_combine(Steps::BRICK, array_map(Steps::label(...), Steps::BRICK));
        }

        $used = DB::table('work_entries')->where('business_id', $business->getKey())->where('trade', $trade)->whereNotNull('step')->whereNull('dropped_at')->selectRaw('step')->union(DB::table('work_wage_rates')->where('business_id', $business->getKey())->where('trade', $trade)->whereNotNull('step')->selectRaw('step'))->pluck('step')->all();
        $words = array_merge($used, $trade === Trades::FURNITURE ? array_values((array) __('work_wages.furniture_steps')) : []);
        $out = [];

        foreach ($words as $w) {
            $out[Steps::key($w)] ??= $w;
        }

        sort($out);

        return array_combine($out, $out);
    }
}
