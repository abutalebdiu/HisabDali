<?php

namespace App\Modules\FatCosts\Requests;

use App\Modules\DairyCosts\Models\DairyFeeding;
use App\Modules\DairyCosts\Requests\FeedRequest;
use App\Modules\FatCosts\Support\FatFarm;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/** M59.02 "Today's feed" of a fattening farm: for all, one lot ("lot:<id>") or chosen ones; alike, by weight or by an own share. Added by hand (batch 36). */
class FatFeedRequest extends FeedRequest
{
    public const SPLITS = ['alike', 'weight', 'own'];

    public function rules(): array
    {
        $lots = array_map(fn (string $id) => 'lot:'.$id, array_map(strval(...), array_keys(FatFarm::lots(CurrentBusiness::get()))));

        return ['who' => ['required', ...FieldRules::oneOf(['all', 'chosen', ...$lots])], 'split' => ['required', ...FieldRules::oneOf(self::SPLITS)]] + parent::rules();
    }

    /** @return array<string, mixed> as FatFeedings::write() takes it */
    public function details(): array
    {
        $v = parent::details();
        $v['by_weight'] = $v['split'] === 'weight';
        $v['split'] === 'own' || $v['shares'] = [];

        if (str_starts_with((string) $v['who'], 'lot:')) {
            $v['fat_lot_id'] = substr((string) $v['who'], 4);
            $v['who'] = DairyFeeding::LOT;
        }

        unset($v['split']);

        return $v;
    }

    public function attributes(): array
    {
        return ['split' => __('fat_costs.feed.split'), 'units' => __('fat_costs.feed.chosen')] + parent::attributes();
    }
}
