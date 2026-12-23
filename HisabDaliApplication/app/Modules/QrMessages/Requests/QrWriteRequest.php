<?php

namespace App\Modules\QrMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\QrCodes\Models\QrCode;
use App\Modules\QrCodes\Support\QrCodes;
use App\Modules\QrMessages\Support\QrMessages;
use App\Modules\QrMessages\Support\QrMessageSettings;
use App\Modules\QrMessages\Support\QrMessageSwitch;
use App\Support\FieldRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;

/** M35.04 The form on the page behind a code. "website" is a box people do not see: only a machine fills it. Added by hand (batch 23). */
class QrWriteRequest extends FormRequest
{
    private ?QrCode $code = null;

    public function authorize(): bool
    {
        return true;
    }

    /** The code of the address, or null. */
    public function code(): ?QrCode
    {
        return $this->code ??= QrCodes::byToken((string) $this->route('token'));
    }

    protected function mobileFields(): array
    {
        return ['mobile'];
    }

    protected function textFields(): array
    {
        return ['body'];
    }

    public function rules(): array
    {
        if ($this->code() === null) {
            return [];
        }

        [$min, $max] = (array) QrMessageSettings::get('body');
        $first = Carbon::now('Asia/Dhaka')->subDays((int) QrMessageSettings::get('happened_days'))->toDateString();

        return [
            'topic' => ['required', ...FieldRules::oneOf(QrMessageSwitch::topics($this->code()))],
            'body' => ['nullable', 'required_unless:topic,'.implode(',', QrMessageSwitch::NO_WORDS), 'string', 'min:'.$min, 'max:'.$max],
            'photo' => self::photoRules(),
            'mobile' => ['nullable', ...FieldRules::mobile()],
            'happened_on' => ['nullable', ...FieldRules::businessDate(), 'after_or_equal:'.$first],
            'link' => ['required', 'string', 'regex:/^[a-z0-9]{'.QrMessages::LINK_LENGTH.'}$/'],
            'website' => ['nullable', 'max:0'],
        ];
    }

    /** @return list<string> */
    public static function photoRules(): array
    {
        return ['nullable', 'file', 'mimes:'.implode(',', (array) QrMessageSettings::get('photo_mimes')), 'max:'.(int) QrMessageSettings::get('photo_kb'), 'dimensions:max_width=12000,max_height=12000'];
    }

    /** @return array{topic: string, body: ?string, mobile: ?string, happened_on: ?string, link: string} */
    public function message(): array
    {
        return ['topic' => (string) $this->validated('topic'), 'body' => $this->validated('body'), 'mobile' => $this->validated('mobile'),
            'happened_on' => $this->validated('happened_on'), 'link' => (string) $this->validated('link')];
    }

    public function photo(): ?UploadedFile
    {
        $file = $this->file('photo');

        return $file instanceof UploadedFile ? $file : null;
    }

    public function messages(): array
    {
        return [
            'topic.required' => __('qr_messages.errors.topic'), 'body.required_unless' => __('qr_messages.errors.empty'),
            'website.max' => __('qr_messages.errors.not_now'), 'link.required' => __('qr_messages.errors.again'), 'link.regex' => __('qr_messages.errors.again'),
        ];
    }

    public function attributes(): array
    {
        return (array) __('qr_messages.fields');
    }

    protected function getRedirectUrl(): string
    {
        return route('qr.write', (string) $this->route('token'));
    }
}
