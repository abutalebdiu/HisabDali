<?php

namespace App\Modules\ServiceRatings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceRatings\Models\StandingStep;
use App\Modules\ServiceRatings\Support\RatingRules;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M81.12 An admin sends a provider to training, or pauses its new bookings for some days or until further notice; the provider reads the words. Added by hand (batch 24). */
class StandingStepRequest extends FormRequest
{
    public const KINDS = [StandingStep::TRAINING, StandingStep::PAUSE, StandingStep::STOP];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['days'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    public function rules(): array
    {
        [$least, $most] = (array) RatingRules::get('note');

        return ['kind' => ['required', ...FieldRules::oneOf(self::KINDS)], 'days' => [Rule::requiredIf($this->input('kind') === StandingStep::PAUSE), 'nullable', ...FieldRules::count(1, (int) RatingRules::get('pause_most'))],
            'note' => ['required', 'string', 'min:'.$least, 'max:'.min(500, $most)]];
    }

    public function attributes(): array
    {
        return __('service_rating.fields');
    }
}
