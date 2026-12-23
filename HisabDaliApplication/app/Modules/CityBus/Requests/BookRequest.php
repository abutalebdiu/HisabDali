<?php

namespace App\Modules\CityBus\Requests;

use App\Support\FieldRules;

/** M40.03 Tickets out of a ticket book. Added by hand (batch 26). */
class BookRequest extends BusForm
{
    protected function numericFields(): array
    {
        return ['book_fare', 'first_no', 'last_no', 'returned'];
    }

    protected function textFields(): array
    {
        return ['book_name', 'series'];
    }

    public function rules(): array
    {
        return ['key' => ['required', 'uuid'], 'round_id' => ['nullable', 'uuid'], 'book_name' => ['nullable', ...FieldRules::shortText(60)], 'book_fare' => ['required', ...FieldRules::money(), 'max:100000'], 'series' => ['nullable', ...FieldRules::shortText(20)],
            'first_no' => ['required', ...FieldRules::count(0, 999999999)], 'last_no' => ['required', ...FieldRules::count(0, 999999999)], 'returned' => ['nullable', ...FieldRules::count(0, 100000)]];
    }

    /** @return array{key: string, round_id: ?string, name: ?string, fare: int, series: ?string, first: int, last: int, returned: int} */
    public function values(): array
    {
        $v = $this->validated();

        return ['key' => $v['key'], 'round_id' => $v['round_id'] ?? null, 'name' => $v['book_name'] ?? null, 'fare' => $this->paisa('book_fare'), 'series' => $v['series'] ?? null, 'first' => (int) $v['first_no'], 'last' => (int) $v['last_no'], 'returned' => (int) ($v['returned'] ?? 0)];
    }
}
