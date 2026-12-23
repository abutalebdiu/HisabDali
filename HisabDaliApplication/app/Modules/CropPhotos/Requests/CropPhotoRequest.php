<?php

namespace App\Modules\CropPhotos\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\CropPhotos\Models\CropPhoto;
use App\Modules\CropPhotos\Support\PlantChoice;
use App\Modules\FarmCases\Support\CaseSettings;
use App\Support\FieldRules;

/** M27.01 One look at a sick plant. ask=1 is the button that shows the pictures to the AI: it needs the tick every time. Added by hand (batch 25). */
class CropPhotoRequest extends FormRequest
{
    use PictureRules;

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['began_days'];
    }

    protected function textFields(): array
    {
        return ['words'];
    }

    public function rules(): array
    {
        return $this->pictureRules((int) CaseSettings::get('look_photos'), true) + [
            'plant' => ['required', 'string', fn (string $a, mixed $v, \Closure $fail) => PlantChoice::resolve($v) === null ? $fail(__('crop_photos.errors.plant')) : null],
            'plant_part' => ['required', ...FieldRules::oneOf(CropPhoto::PARTS)],
            'began_days' => ['nullable', ...FieldRules::count(0, (int) CaseSettings::get('began_max'))],
            'words' => ['nullable', 'string', 'max:'.(int) CaseSettings::get('words_max')],
            'ask' => ['nullable', 'boolean'],
            'notice' => ['exclude_unless:ask,1', 'accepted'],
            'form_key' => ['required', 'uuid'],
        ];
    }

    /** @return array{crop_id: string, operation_id: ?string, plant_part: string, began_days: ?int, words: ?string, form_key: string} */
    public function values(): array
    {
        $v = $this->validated();

        return PlantChoice::resolve($v['plant']) + [
            'plant_part' => (string) $v['plant_part'], 'began_days' => isset($v['began_days']) ? (int) $v['began_days'] : null,
            'words' => filled($v['words'] ?? null) ? trim((string) $v['words']) : null, 'form_key' => strtolower((string) $v['form_key']),
        ];
    }

    public function attributes(): array
    {
        return __('crop_photos.fields');
    }

    public function messages(): array
    {
        return $this->pictureMessages((int) CaseSettings::get('look_photos')) + ['notice.accepted' => __('crop_photos.errors.notice')];
    }
}
