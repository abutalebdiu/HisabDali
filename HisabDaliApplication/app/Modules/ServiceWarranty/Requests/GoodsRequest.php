<?php

namespace App\Modules\ServiceWarranty\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceWarranty\Models\GoodsLine;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M81.13 Things for the list of goods: many at once, one on each line ("চেয়ার ৬টা"), or one with its state, a picture and a value. Added by hand (batch 24). */
class GoodsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['goods_quantity', 'goods_value'];
    }

    protected function textFields(): array
    {
        return ['goods_name', 'goods_note'];
    }

    public function rules(): array
    {
        $many = $this->has('goods_many');

        return $many ? ['goods_many' => ['required', ...FieldRules::longText(6000)]] : [
            'goods_name' => ['required', ...FieldRules::shortText(100)],
            'goods_quantity' => ['required', ...FieldRules::count(1, 999)],
            'goods_state' => ['required', ...FieldRules::oneOf(GoodsLine::STATES)],
            'goods_note' => ['nullable', ...FieldRules::shortText(200)],
            'goods_value' => ['nullable', ...FieldRules::moneyOrZero()],
            'goods_photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) BookingRules::get('photo_kb')],
        ];
    }

    /** What Goods::add() takes. @return list<array{name: string, quantity: int, state?: string, note?: ?string, value_paisa?: ?int}> */
    public function lines(): array
    {
        if ($this->has('goods_many')) {
            return array_values(array_filter(array_map(self::read(...), preg_split('/\R/u', (string) $this->validated('goods_many')) ?: [])));
        }

        return [['name' => (string) $this->validated('goods_name'), 'quantity' => (int) $this->validated('goods_quantity'), 'state' => (string) $this->validated('goods_state'), 'note' => $this->validated('goods_note'),
            'value_paisa' => filled($this->validated('goods_value')) ? Money::toPaisa((string) $this->validated('goods_value')) : null]];
    }

    /** "চেয়ার ৬টা", "Chair x 6", "Chair 6 pcs". A number with nothing that says it is a count belongs to the name ("টিভি ৩২"). @return array{name: string, quantity: int}|null */
    private static function read(string $line): ?array
    {
        $line = trim((string) preg_replace('/^[\s\-•*.]+/u', '', $line));

        if ($line === '') {
            return null;
        }
        if (preg_match('/^(.*\S)\s*(?:[x×=:]\s*([\d০-৯]{1,3})|[\s,\-]([\d০-৯]{1,3})\s*(?:টা|টি|খানা|পিস|pcs|pc|pieces?))\.?$/iu', $line, $m) === 1) {
            $count = (int) BanglaInput::digits(($m[2] ?? '') !== '' ? $m[2] : ($m[3] ?? ''));

            if ($count > 0) {
                return ['name' => mb_substr(rtrim($m[1], ' ,-:'), 0, 100), 'quantity' => $count];
            }
        }

        return ['name' => mb_substr($line, 0, 100), 'quantity' => 1];
    }

    public function attributes(): array
    {
        $w = fn (string $key) => (string) __('service_warranty.goods.'.$key);

        return ['goods_many' => $w('things'), 'goods_name' => $w('name'), 'goods_quantity' => $w('quantity'), 'goods_state' => $w('state'), 'goods_note' => $w('note'), 'goods_value' => $w('value'), 'goods_photo' => $w('photo')];
    }
}
