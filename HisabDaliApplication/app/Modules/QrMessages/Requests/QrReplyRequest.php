<?php

namespace App\Modules\QrMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrMessages\Support\QrMessageSettings;
use Illuminate\Http\UploadedFile;

/** M35.04 One more line of the sender: words, a picture or both. Added by hand (batch 23). */
class QrReplyRequest extends FormRequest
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
        [$min, $max] = (array) QrMessageSettings::get('answer');

        return ['body' => ['nullable', 'required_without:photo', 'string', 'min:'.$min, 'max:'.$max], 'photo' => QrWriteRequest::photoRules()];
    }

    public function photo(): ?UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }

    public function messages(): array
    {
        return ['body.required_without' => __('qr_messages.errors.empty')];
    }

    public function attributes(): array
    {
        return (array) __('qr_messages.fields');
    }

    protected function getRedirectUrl(): string
    {
        return route('qr.talk', (string) $this->route('link'));
    }
}
