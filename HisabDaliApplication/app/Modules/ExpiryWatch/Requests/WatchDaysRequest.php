<?php

namespace App\Modules\ExpiryWatch\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ExpiryWatch\Support\WatchSettings;
use App\Modules\FeedGoods\Models\FeedGood;
use App\Modules\FeedGoods\Support\ShopWords;
use App\Support\FieldRules;

/** M60.04 Days before the end at which the shop hears, by kind of good; 0 = never. Added by hand (batch 37). */
class WatchDaysRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days.*', 'again_days'];
    }

    public function rules(): array
    {
        $day = ['required', ...FieldRules::count(0, (int) WatchSettings::get('days_max'))];

        return ['days' => ['required', 'array:'.implode(',', FeedGood::EXPIRES)], 'again_days' => $day] + collect(ShopWords::kinds(FeedGood::EXPIRES))->mapWithKeys(fn (string $k) => ['days.'.$k => $day])->all();
    }

    public function attributes(): array
    {
        return ['again_days' => __('expiry_watch.days.again')] + collect(FeedGood::EXPIRES)->mapWithKeys(fn (string $k) => ['days.'.$k => __('feed_goods.options.kind.'.$k)])->all();
    }
}
