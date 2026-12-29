<?php

namespace App\Modules\FactoryBuyers\Requests;

use App\Modules\FactoryBuyers\Support\BuyerSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Carbon\CarbonImmutable;

/** M70.05 The day, the place and the packing: the same for a new order and a changed one. Added by hand (batch 42). */
trait TidiesDays
{
    /** A mobile number belongs to the buyer, not into words that are printed. */
    private const NUMBER = 'not_regex:/[0০][1১][3-9৩-৯](?:[\s\-]*[0-9০-৯]){8}/u';

    /** Bangla digits of a day; what is no text stays as it came and is refused. @return array<string, mixed> */
    private function days(string ...$fields): array
    {
        $out = [];

        foreach ($fields as $f) {
            $v = $this->input($f);
            $out[$f] = is_string($v) ? (trim((string) BanglaInput::digits($v)) ?: null) : $v;
        }

        return $out;
    }

    /** What is typed as a quantity by line; empty and 0 are left out. @return array<string, mixed> */
    private function typed(string $field): array
    {
        return array_filter(is_array($this->input($field)) ? $this->input($field) : [], fn (mixed $n) => is_array($n) || (is_numeric($n) ? (float) $n !== 0.0 : filled($n)));
    }

    /** @return array<string, mixed> */
    private function words(int $max): array
    {
        return ['nullable', self::NUMBER, ...FieldRules::shortText($max)];
    }

    /** @return list<mixed> */
    private function ahead(): array
    {
        $today = BuyerSettings::today();

        return [...FieldRules::planDate(), 'after_or_equal:'.$today, 'before_or_equal:'.CarbonImmutable::parse($today)->addDays((int) BuyerSettings::get('ahead_days'))->toDateString()];
    }

    /** @return array<string, mixed> */
    private function orderRules(): array
    {
        return ['buyer_number' => $this->words(60), 'needed_on' => ['required', ...$this->ahead()], 'place' => $this->words(200), 'packing' => $this->words(200)];
    }

    /** @return array<string, string> */
    private function orderMessages(): array
    {
        return ['needed_on.after_or_equal' => __('factory_buyers.errors.past'), 'needed_on.before_or_equal' => __('factory_buyers.errors.far'), 'ready_on.before_or_equal' => __('factory_buyers.errors.far')] + array_fill_keys(array_map(fn (string $f) => $f.'.not_regex', ['buyer_number', 'place', 'packing', 'note', 'took_by', 'vehicle', 'more_word']), (string) __('factory_buyers.errors.number_in_words'));
    }

    public function attributes(): array
    {
        $f = array_map(strval(...), (array) __('factory_buyers.fields'));

        return $f + ['goods.*.qty' => $f['qty'], 'goods.*.rate' => $f['rate'], 'more.*.qty' => $f['qty'], 'more.*.rate' => $f['rate'], 'more.*.item' => $f['good'], 'lines.*' => $f['qty']];
    }
}
