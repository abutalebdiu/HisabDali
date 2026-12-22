<?php

namespace App\Modules\AreaMessages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AreaMessages\Models\AreaMessage;
use App\Modules\AreaMessages\Support\AreaMessages;
use App\Modules\AreaMessages\Support\AreaSettings;
use App\Modules\BusinessTypes\Support\BusinessTypeCatalog;
use App\Modules\Sms\Support\SmsText;
use App\Support\BanglaInput;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;
use Throwable;

/** M22.05 A message to a place. Links only to pages of our own; a mobile number typed in the words is let through, since a help line may be the point. Added by hand (batch 18). */
class AreaMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['title_bn', 'title_en'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        foreach (['body_bn', 'body_en', 'sms_bn', 'sms_en'] as $key) {
            // New lines stay.
            $this->merge([$key => is_string($this->input($key)) && trim($this->input($key)) !== '' ? trim(str_replace("\r\n", "\n", $this->input($key))) : null]);
        }

        $this->merge([
            'by_sms' => $this->boolean('by_sms'), 'at_night' => $this->boolean('at_night'),
            'send_day' => BanglaInput::digits($this->input('send_day')) ?: null, 'send_time' => BanglaInput::digits($this->input('send_time')) ?: null,
        ]);
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', ...FieldRules::oneOf(AreaMessage::KINDS)],
            'place' => ['required', 'string', function ($attribute, $value, $fail) {
                if ($value !== AreaMessage::COUNTRY && AreaMessages::findPlace((string) $value) === null) {
                    $fail(__('area_messages.errors.place'));
                }
            }],
            'who' => ['required', ...FieldRules::oneOf(AreaMessage::WHO)],
            'business_types' => ['nullable', 'array', 'max:100'],
            'business_types.*' => ['string', 'in:'.implode(',', BusinessTypeCatalog::all()->pluck('key')->all())],
            'title_bn' => ['required', 'string', 'min:3', 'max:100'],
            'title_en' => ['nullable', 'string', 'min:3', 'max:100', 'required_with:body_en'],
            'body_bn' => ['required', 'string', 'min:5', 'max:480'],
            'body_en' => ['nullable', 'string', 'min:5', 'max:480', 'required_with:title_en'],
            'link' => ['nullable', 'string', 'max:300', function ($attribute, $value, $fail) {
                if (AreaMessages::ownPath((string) $value) === null) {
                    $fail(__('area_messages.errors.link'));
                }
            }],
            'by_sms' => ['boolean'],
            'sms_bn' => ['nullable', 'required_if:by_sms,true', 'string', 'min:5', 'max:480'],
            'sms_en' => ['nullable', 'string', 'min:5', 'max:480'],
            'at_night' => ['boolean'],
            'send_day' => ['nullable', 'required_with:send_time', ...FieldRules::planDate()],
            'send_time' => ['nullable', 'required_with:send_day', 'date_format:H:i'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (($at = $this->sendAt()) !== null && ($at->lt(now()->subMinute()) || $at->gt(now()->addDays((int) AreaSettings::get('days_ahead'))))) {
                $validator->errors()->add('send_day', __('area_messages.errors.send_at', ['days' => Display::number((int) AreaSettings::get('days_ahead'))]));
            }

            foreach (['sms_bn', 'sms_en'] as $key) {
                if ($this->boolean('by_sms') && filled($this->input($key)) && SmsText::segments((string) $this->input($key)) > (int) AreaSettings::get('sms_parts_max')) {
                    $validator->errors()->add($key, __('area_messages.errors.sms_long', ['max' => Display::number((int) AreaSettings::get('sms_parts_max'))]));
                }
            }
        }];
    }

    /** The typed day and time are Dhaka's. */
    private function sendAt(): ?Carbon
    {
        try {
            return filled($this->input('send_day')) && filled($this->input('send_time')) ? Carbon::createFromFormat('Y-m-d H:i', $this->input('send_day').' '.$this->input('send_time'), 'Asia/Dhaka')->utc() : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> as AreaMessages::save() takes them */
    public function values(): array
    {
        $data = $this->validated();
        $sms = (bool) $data['by_sms'];

        return [
            'kind' => $data['kind'], 'place' => $data['place'], 'who' => $data['who'],
            'business_types' => $data['who'] === AreaMessage::OWNERS ? array_values(array_unique((array) ($data['business_types'] ?? []))) : [],
            'title_bn' => $data['title_bn'], 'title_en' => $data['title_en'] ?? null, 'body_bn' => $data['body_bn'], 'body_en' => $data['body_en'] ?? null,
            'link' => filled($data['link'] ?? null) ? AreaMessages::ownPath($data['link']) : null,
            'by_sms' => $sms, 'sms_bn' => $sms ? $data['sms_bn'] : null, 'sms_en' => $sms ? ($data['sms_en'] ?? null) : null,
            'at_night' => $sms && $data['at_night'] && $data['kind'] === AreaMessage::IMPORTANT, 'send_at' => $this->sendAt(),
        ];
    }

    public function attributes(): array
    {
        return __('area_messages.fields');
    }
}
