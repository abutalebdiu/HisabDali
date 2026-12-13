<?php

namespace App\Modules\SystemHealth\Requests;

use App\Http\Requests\FormRequest;
use App\Models\PlatformAdmin;
use App\Modules\SystemHealth\Support\AlertRules;
use App\Modules\SystemHealth\Support\MonitorSettings;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * M26.03 and M26.02 alert settings (PG-D03 groups "Monitoring" and
 * "Backup alerts"). Added by hand (a settings form like the fee settings):
 *
 *  - every threshold within its rule's range (FR-M24.01-10); Bangla digits
 *    accepted ("১৫০০" → 1500, edge case "Mixed digits");
 *  - warning < critical for "higher is worse" rules, warning > critical for
 *    "lower is worse" rules (cert.expiry, app.crash_free);
 *  - on-call admins: up to 4 active platform admins (1 to 4 before the pilot, OI-141);
 *  - change_reason 10 to 500 characters, kept in the audit log;
 *  - step-up: a fresh authenticator code (checked in the controller);
 *  - a save that changes nothing is refused.
 */
class MonitorSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return [...array_keys(MonitorSettings::THRESHOLDS), 'code'];
    }

    protected function textFields(): array
    {
        return ['change_reason'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['oncall_admin_ids' => array_values(array_filter((array) $this->input('oncall_admin_ids', [])))]);
    }

    public function rules(): array
    {
        $rules = [
            'oncall_admin_ids' => ['array', 'max:4'],
            'oncall_admin_ids.*' => ['uuid', Rule::exists('platform_admins', 'user_id')->where('status', PlatformAdmin::ACTIVE)],
            'change_reason' => ['required', ...FieldRules::shortText(500), 'min:10'],
            'code' => ['required', 'string', 'max:20'],
        ];

        foreach (array_keys(MonitorSettings::THRESHOLDS) as $key) {
            [$min, $max] = MonitorSettings::range($key);
            $rules[$key] = ['required', 'numeric', 'min:'.$min, 'max:'.$max];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach (AlertRules::RULES as $rule) {
                    if ($rule['warn'] === null || $rule['critical'] === null) {
                        continue;
                    }
                    $warn = (float) $this->input($rule['warn']);
                    $critical = (float) $this->input($rule['critical']);
                    $wrong = $rule['direction'] === 'low' ? $warn <= $critical : $warn >= $critical;
                    if ($wrong) {
                        $validator->errors()->add($rule['warn'], __('system_health.settings.errors.'.($rule['direction'] === 'low' ? 'warn_above' : 'warn_below')));
                    }
                }

                if (MonitorSettings::changes(MonitorSettings::all(), $this->valuesToSave() + MonitorSettings::all()) === []) {
                    $validator->errors()->add('change_reason', __('system_health.settings.errors.no_change'));
                }
            },
        ];
    }

    /** @return array<string, mixed> */
    public function valuesToSave(): array
    {
        $out = [];
        foreach (MonitorSettings::THRESHOLDS as $key => $default) {
            $v = $this->input($key);
            $out[$key] = is_int($default) && (float) $v === floor((float) $v) ? (int) $v : (float) $v;
        }
        $ids = array_values(array_unique(array_map('strval', (array) $this->input('oncall_admin_ids', []))));
        sort($ids);
        $out['oncall_admin_ids'] = $ids;

        return $out;
    }

    public function attributes(): array
    {
        $attributes = ['change_reason' => __('system_health.settings.change_reason'), 'oncall_admin_ids' => __('system_health.settings.oncall'), 'code' => __('system_health.restore.code')];
        foreach (array_keys(MonitorSettings::THRESHOLDS) as $key) {
            $attributes[$key] = __('system_health.settings.keys.'.$key);
        }

        return $attributes;
    }
}
