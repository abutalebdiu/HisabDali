<?php

namespace App\Modules\BankRecon\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\BankRecon\Support\ReconSettings;

/** M13.16 The words for finishing with something left over, or for opening again. Added by hand (batch 15). */
class ReconReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function textFields(): array
    {
        return ['finish_note', 'reason'];
    }

    public function rules(): array
    {
        [$min, $max] = ReconSettings::reason();

        return $this->routeIs('*.reopen') ? ['reason' => ['required', 'string', "min:{$min}", "max:{$max}"]] : ['finish_note' => ['nullable', 'string', "min:{$min}", "max:{$max}"]];
    }

    public function attributes(): array
    {
        return ['finish_note' => __('bank_recons.finish.note'), 'reason' => __('bank_recons.reopen.reason')];
    }
}
