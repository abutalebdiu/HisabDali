<?php

namespace App\Modules\FarmCases\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CropPhotos\Requests\PictureRules;
use App\Modules\FarmCases\Models\FarmCaseMessage;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Modules\FarmCases\Support\CaseWords;
use App\Support\FieldRules;

/** M27.04 An expert's answer, question back or note. A dose typed in words is refused: it comes out of a linked entry. Added by hand (batch 25). */
class CaseAnswerRequest extends FormRequest
{
    use PictureRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) CaseSettings::get('answer');
        $note = $this->input('kind') === FarmCaseMessage::NOTE;

        return $this->pictureRules((int) CaseSettings::get('photos'), false) + [
            'kind' => ['required', ...FieldRules::oneOf([FarmCaseMessage::ANSWER, FarmCaseMessage::ASK_BACK, FarmCaseMessage::NOTE])],
            'body' => ['required', 'string', 'min:'.$min, 'max:'.$max, fn (string $a, mixed $v, \Closure $fail) => ! $note && CaseWords::hasDose((string) $v) ? $fail(__('farm_cases.errors.dose')) : null],
            'entries' => ['nullable', 'array', 'max:'.(int) CaseSettings::get('entries')],
            'entries.*' => ['string', 'max:120'],
            'see_somebody' => ['nullable', 'boolean'],
            'form_key' => ['nullable', 'uuid'],
        ];
    }

    public function attributes(): array
    {
        return ['body' => __('farm_cases.message'), 'entries' => __('farm_cases.fields.entries'), 'kind' => __('farm_cases.fields.kind')];
    }

    public function messages(): array
    {
        return $this->pictureMessages((int) CaseSettings::get('photos'));
    }
}
