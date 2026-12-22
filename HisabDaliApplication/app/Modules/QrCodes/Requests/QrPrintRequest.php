<?php

namespace App\Modules\QrCodes\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrCodes\Support\QrSettings;
use App\Modules\QrCodes\Support\QrSheet;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/** M35.01 Which stickers, how big and how many. Sent with GET, so the page can be opened again. Added by hand (batch 18). */
class QrPrintRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['copies', 'skip'];
    }

    public function rules(): array
    {
        $most = (int) QrSettings::get('max_stickers');

        return [
            'codes' => ['required', 'array', 'max:'.$most],
            'codes.*' => ['required', 'uuid', 'distinct'],
            'size' => ['nullable', ...FieldRules::oneOf(QrSheet::SIZES)],
            'copies' => ['nullable', ...FieldRules::count(1, $most)],
            'skip' => ['nullable', ...FieldRules::count(0, 100)],
            'words' => ['nullable', ...FieldRules::oneOf(['bn', 'en'])],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $most = (int) QrSettings::get('max_stickers');

            if ($validator->errors()->isEmpty() && count((array) $this->input('codes')) * $this->copies() > $most) {
                $validator->errors()->add('copies', __('qr_codes.errors.too_many', ['most' => Display::number($most)]));
            }
        }];
    }

    public function size(): string
    {
        return (string) ($this->input('size') ?: 'medium');
    }

    public function copies(): int
    {
        return max(1, (int) ($this->input('copies') ?: 1));
    }

    /** Empty places at the start, never a whole page of them. */
    public function skip(): int
    {
        return min(max(0, (int) $this->input('skip')), QrSheet::layout($this->size())['per_page'] - 1);
    }

    public function messages(): array
    {
        return ['codes.required' => __('qr_codes.errors.pick_one')];
    }

    public function attributes(): array
    {
        return (array) __('qr_codes.fields');
    }
}
