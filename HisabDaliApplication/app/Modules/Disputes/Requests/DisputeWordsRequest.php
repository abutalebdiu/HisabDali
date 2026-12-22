<?php

namespace App\Modules\Disputes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Complaints\Support\ComplaintSettings;
use App\Modules\Disputes\Support\DisputeSettings;
use Illuminate\Http\UploadedFile;

/** M20.02 Words and up to three pictures, from whichever side. Whose dispute it is is decided by the controller. Added by hand (batch 16). */
class DisputeWordsRequest extends FormRequest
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
        [$min, $max] = (array) DisputeSettings::get('body');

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
        return ['photos.*' => __('dispute.fields.photos'), 'lines.*' => __('dispute.fields.qty')] + (array) __('dispute.fields');
    }
}
