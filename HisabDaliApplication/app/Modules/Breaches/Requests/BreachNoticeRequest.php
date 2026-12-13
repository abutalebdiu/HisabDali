<?php

namespace App\Modules\Breaches\Requests;

use App\Modules\Breaches\Models\BreachIncident;
use App\Modules\Breaches\Support\BreachNotices;
use Illuminate\Validation\Rule;

/**
 * M26.08 The notice's four parts in Bangla and English and its channels
 * (§2 "Notice"). Added by hand; lengths per part, in_app always.
 */
class BreachNoticeRequest extends BreachFormRequest
{
    protected function textFields(): array
    {
        return array_merge(...array_map(fn ($p) => [$p.'_bn', $p.'_en'], array_keys(BreachNotices::PARTS)));
    }

    public function rules(): array
    {
        $rules = ['channels' => ['required', 'array'], 'channels.*' => [Rule::in(BreachIncident::CHANNELS)]];

        foreach (BreachNotices::PARTS as $part => [$min, $max]) {
            foreach (['bn', 'en'] as $l) {
                $rules[$part.'_'.$l] = ['required', 'string', 'min:'.$min, 'max:'.$max];
            }
        }

        return $rules;
    }

    public function vars(): array
    {
        return $this->only($this->textFields());
    }

    public function attributes(): array
    {
        $out = ['channels' => __('breaches.fields.channels')];

        foreach (array_keys(BreachNotices::PARTS) as $part) {
            $out[$part.'_bn'] = __('breaches.notice.'.$part).' (বাংলা)';
            $out[$part.'_en'] = __('breaches.notice.'.$part).' (English)';
        }

        return $out;
    }
}
