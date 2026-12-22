<?php

namespace App\Modules\PriceOffers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\PriceOffers\Support\PriceOfferSettings;
use App\Modules\Stock\Support\Num;
use App\Modules\Storefront\Support\BuyerArea;
use App\Support\FieldRules;
use App\Support\Site\Locations;

/** M16.05 A buyer names a price for one product. Added by hand (batch 17). */
class PriceAskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['qty', 'rate'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        return [
            'variant' => ['required', 'uuid'],
            'qty' => ['required', ...FieldRules::quantity()],
            'rate' => ['required', ...FieldRules::money()],
        ] + self::shared();
    }

    /** @return array<string, mixed> the words and the place, the same in both forms */
    protected static function shared(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:'.((array) PriceOfferSettings::get('note'))[1]],
            'district' => ['required', ...FieldRules::oneOf(array_keys(Locations::districts()))],
        ];
    }

    public function milli(): int
    {
        return Num::parse((string) $this->validated('qty'), Num::QTY);
    }

    public function ratePaisa(): int
    {
        return Money::toPaisa((string) $this->validated('rate'));
    }

    /** The upazila comes along when it is the buyer's own area. @return array{district: string, upazila: ?string} */
    public function place(): array
    {
        $district = (string) $this->validated('district');

        return ['district' => $district, 'upazila' => BuyerArea::district() === $district ? BuyerArea::upazila() : null];
    }

    public function attributes(): array
    {
        return __('price_offer.fields') + ['lines.*.qty' => __('price_offer.fields.qty'), 'lines.*.rate' => __('price_offer.fields.rate'), 'words.*' => __('price_offer.fields.words')];
    }
}
