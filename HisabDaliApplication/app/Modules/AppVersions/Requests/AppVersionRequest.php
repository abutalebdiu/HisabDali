<?php

namespace App\Modules\AppVersions\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\AppVersions\Models\AppVersion;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Validation\Validator;

/**
 * Added by hand: M25.07 thresholds of one platform (PG-D17 form, SRS
 * fields min_supported_build, min_push_build, latest_build, message_bn,
 * message_en, store_url, reason). Rules:
 *  - min_push_build ≤ min_supported_build ≤ latest_build (FR-M25.07-10,
 *    MSG-M25.07-10); builds 1–1,000,000, Bangla digits read as English;
 *  - messages 10–300 characters each; store link https://, required for Android;
 *  - a reason, 10–250 (audited);
 *  - the row must not have changed since the form was opened (check on
 *    updated_at, MSG-M24.01-14 style), and something must change.
 */
class AppVersionRequest extends FormRequest
{
    public const FIELDS = ['min_push_build', 'min_supported_build', 'latest_build', 'message_bn', 'message_en', 'store_url'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['min_push_build', 'min_supported_build', 'latest_build'];
    }

    protected function textFields(): array
    {
        return ['message_bn', 'message_en', 'store_url', 'reason'];
    }

    public function rules(): array
    {
        $max = (int) config('hisabdali.app_versions.max_build', 1000000);
        $reason = config('hisabdali.app_versions.reason', [10, 250]);
        $android = $this->platform() === 'android';

        return [
            'min_push_build' => ['required', ...FieldRules::count(1, $max)],
            'min_supported_build' => ['required', ...FieldRules::count(1, $max)],
            'latest_build' => ['required', ...FieldRules::count(1, $max)],
            'message_bn' => ['required', ...FieldRules::shortText(300), 'min:10'],
            'message_en' => ['required', ...FieldRules::shortText(300), 'min:10'],
            'store_url' => [$android ? 'required' : 'nullable', ...FieldRules::shortText(300), 'url:https', 'starts_with:https://'],
            'reason' => ['required', ...FieldRules::shortText($reason[1]), 'min:'.$reason[0]],
            'loaded_at' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $push = (int) $this->input('min_push_build');
                $min = (int) $this->input('min_supported_build');
                $latest = (int) $this->input('latest_build');

                if ($push > $min || $min > $latest) {
                    $validator->errors()->add('min_supported_build', __('app_versions.invalid_order'));

                    return;
                }

                $row = $this->row();

                if ($row->exists && (string) $this->input('loaded_at') !== (string) $row->updated_at?->getTimestamp()) {
                    $validator->errors()->add('reason', __('app_versions.changed_meanwhile', ['time' => Display::digits($row->updated_at?->timezone('Asia/Dhaka')->format('d/m/Y H:i') ?? '')]));

                    return;
                }

                if ($row->exists && $this->values() == $row->only(self::FIELDS)) {
                    $validator->errors()->add('reason', __('app_versions.no_change'));
                }
            },
        ];
    }

    /** The values to save, with an empty store link as null. @return array<string, mixed> */
    public function values(): array
    {
        $values = $this->safe()->only(self::FIELDS);
        $values['store_url'] = filled($values['store_url'] ?? null) ? $values['store_url'] : null;

        foreach (['min_push_build', 'min_supported_build', 'latest_build'] as $field) {
            $values[$field] = (int) $values[$field];
        }

        return $values;
    }

    /** android, ios or web from the URL. */
    public function platform(): string
    {
        return (string) $this->route('platform');
    }

    /** The platform's row (unsaved when it has none yet). */
    public function row(): AppVersion
    {
        return AppVersion::forPlatform($this->platform());
    }

    public function attributes(): array
    {
        return [
            'min_push_build' => __('app_versions.fields.min_push_build'),
            'min_supported_build' => __('app_versions.fields.min_supported_build'),
            'latest_build' => __('app_versions.fields.latest_build'),
            'message_bn' => __('app_versions.fields.message_bn'),
            'message_en' => __('app_versions.fields.message_en'),
            'store_url' => __('app_versions.fields.store_url'),
            'reason' => __('app_versions.fields.reason'),
        ];
    }
}
