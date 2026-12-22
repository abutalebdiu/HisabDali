<?php

namespace App\Modules\Complaints\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Complaints\Support\ComplaintSettings;
use Illuminate\Http\UploadedFile;

/** M20.01 Words and up to three pictures, from whichever side. Whose complaint it is is decided by the controller. Added by hand (batch 15). */
class ComplaintMessageRequest extends FormRequest
{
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
        [$min, $max] = (array) ComplaintSettings::get('body');

        return [
            'body' => ['required', 'string', 'min:'.$min, 'max:'.$max],
            'photos' => ['nullable', 'array', 'max:'.(int) ComplaintSettings::get('photos')],
            'photos.*' => ['file', 'mimes:'.implode(',', (array) ComplaintSettings::get('photo_mimes')), 'max:'.(int) ComplaintSettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'],
        ];
    }

    public function words(): string
    {
        return (string) $this->validated('body');
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($f) => $f instanceof UploadedFile));
    }

    public function attributes(): array
    {
        return ['body' => __('complaint.fields.body'), 'photos' => __('complaint.fields.photos'), 'photos.*' => __('complaint.fields.photos'), 'kind' => __('complaint.fields.kind'), 'asks' => __('complaint.fields.asks')];
    }
}
