<?php

namespace App\Modules\Sellers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Sellers\Support\Licences;
use App\Modules\Sellers\Support\Sellers;
use App\Modules\Sellers\Support\SellerSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/**
 * M24.05 An admin decision on an application or a licence: which one, and
 * always a reason, which the seller reads. The route says which decisions
 * are possible (decisions()). Added by hand (batch 10).
 */
class SellerDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may decide is checked on the route (permission middleware).
        return true;
    }

    protected function textFields(): array
    {
        return ['reason'];
    }

    public function rules(): array
    {
        [$min, $max] = SellerSettings::reason();

        return [
            'decision' => ['required', 'string', Rule::in($this->decisions())],
            'reason' => ['required', 'min:'.$min, ...FieldRules::shortText($max)],
        ];
    }

    /** @return list<string> */
    private function decisions(): array
    {
        return $this->route('sellerLicence') !== null
            ? Licences::DECISIONS
            : Sellers::DECISIONS;
    }

    public function attributes(): array
    {
        return ['decision' => __('sellers.review.decision'), 'reason' => __('sellers.review.reason')];
    }
}
