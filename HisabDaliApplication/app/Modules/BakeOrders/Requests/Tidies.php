<?php

namespace App\Modules\BakeOrders\Requests;

use App\Modules\BakeOrders\Models\BakeOrder;
use App\Modules\BakeOrders\Support\OrderSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M67.03 Fields of the day, the place and the cake: the same for a new order and a changed one. Added by hand (batch 40). */
trait Tidies
{
    /** Bangla digits of a day or an hour; what is no text stays as it came and is refused. @return array<string, mixed> */
    private function days(string ...$fields): array
    {
        $out = [];

        foreach ($fields as $f) {
            $v = $this->input($f);
            $out[$f] = is_string($v) ? (trim((string) BanglaInput::digits($v)) ?: null) : $v;
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function eventRules(): array
    {
        $today = OrderSettings::today();
        // A mobile number belongs to the customer, not into these words.
        $words = fn (int $max) => ['nullable', 'not_regex:/([0-9০-৯][\s\-]*){10}/u', ...FieldRules::shortText($max)];

        return [
            'occasion' => ['required', ...FieldRules::oneOf(BakeOrder::OCCASIONS)],
            'needed_on' => ['required', ...FieldRules::planDate(), 'after_or_equal:'.$today, 'before_or_equal:'.CarbonImmutable::parse($today)->addDays((int) OrderSettings::get('ahead_days'))->toDateString()],
            'needed_at' => ['nullable', 'string', 'date_format:H:i'],
            'given_how' => ['required', ...FieldRules::oneOf([BakeOrder::FETCH, BakeOrder::TAKE])],
            'place' => ['required_if:given_how,'.BakeOrder::TAKE, ...$words(200)],
            'cake_words' => $words(100),
            'packing' => $words(200),
        ];
    }

    /** @return array<string, string> */
    private function eventMessages(): array
    {
        $number = (string) __('bake_orders.errors.number_in_words');

        return ['needed_on.after_or_equal' => __('bake_orders.errors.past'), 'needed_on.before_or_equal' => __('bake_orders.errors.far'), 'place.required_if' => __('bake_orders.errors.place'), 'place.not_regex' => $number, 'cake_words.not_regex' => $number, 'packing.not_regex' => $number];
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('bake_orders.fields'));

        return $f + ['goods.*.qty' => $f['qty'], 'goods.*.rate' => $f['rate'], 'more.*.qty' => $f['qty'], 'more.*.rate' => $f['rate'], 'more.*.item' => $f['good'], 'lines.*' => $f['qty']];
    }
}
