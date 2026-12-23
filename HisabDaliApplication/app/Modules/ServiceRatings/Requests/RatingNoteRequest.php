<?php

namespace App\Modules\ServiceRatings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceRatings\Models\ServiceRating;
use App\Modules\ServiceRatings\Support\RatingRules;
use App\Support\FieldRules;

/** M81.12 Words with a step: a provider asks to look at a rating or an admin hides one (with one of three reasons), an admin keeps or shows one, ends a step, decides about a mark. Added by hand (batch 24). */
class RatingNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        [$least, $most] = (array) RatingRules::get('note');
        $most = $this->routeIs('admin.service_ratings.mark_*') ? 300 : min(500, $most);
        $rules = ['note' => ['required', 'string', 'min:'.$least, 'max:'.$most]];

        return $this->routeIs('panel.service_ratings.report', 'admin.service_ratings.hide') ? ['reason' => ['required', ...FieldRules::oneOf(ServiceRating::REASONS)]] + $rules : $rules;
    }

    public function attributes(): array
    {
        return __('service_rating.fields');
    }
}
