<?php

namespace App\Modules\Pos\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Pos\Support\PosSettings;
use App\Modules\Reports\Support\ModuleSwitch;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;

/**
 * The owner's POS settings (M14.05, M14.06): whether a bill needs an open
 * shift, the difference that needs no reason, printing after a bill, and
 * selling without internet. Written by hand (batch 10).
 */
class PosSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['shift_tolerance'];
    }

    public function rules(): array
    {
        return [
            'shift_required' => ['nullable', 'boolean'],
            'shift_tolerance' => ['required', ...FieldRules::moneyOrZero(), 'max:'.Money::toTaka((int) PosSettings::get('shift.tolerance_max_paisa'))],
            'auto_print' => ['nullable', 'boolean'],
            'offline_enabled' => ['nullable', 'boolean'],
            'receipt_lots' => ['nullable', 'boolean'], // batch 46 (M83.03)
        ];
    }

    public function attributes(): array
    {
        return [
            'shift_required' => __('pos.settings.shift_required'),
            'shift_tolerance' => __('pos.settings.shift_tolerance'),
            'auto_print' => __('pos.settings.auto_print'),
            'offline_enabled' => __('pos.settings.offline_enabled'),
        ];
    }

    /** @return array<string, mixed> the pos_* keys of businesses.settings */
    public function settings(): array
    {
        return [
            'pos_shift_required' => $this->boolean('shift_required'),
            'pos_shift_tolerance_paisa' => Money::toPaisa(number_format((float) $this->validated('shift_tolerance'), 2, '.', '')),
            'pos_auto_print' => $this->boolean('auto_print'),
            'pos_offline_enabled' => $this->boolean('offline_enabled'),
        ] + (ModuleSwitch::on(CurrentBusiness::get(), 'M83') ? ['pos_receipt_lots' => $this->boolean('receipt_lots')] : []);
    }
}
