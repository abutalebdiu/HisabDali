<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Modules\Classifieds\Support\AdText;
use Illuminate\Validation\Validator;

/** M81.02 Words buyers read hold no mobile number, e-mail or link (the number comes with a confirmed booking) and no banned word; the same rule as for ads. Added by hand (batch 22). */
trait ChecksPublicWords
{
    /** @param array<string, bool> $fields field => is it a short name (six digits in a row are refused too) */
    protected function checkWords(Validator $validator, array $fields): void
    {
        foreach ($fields as $field => $short) {
            $text = $this->input($field);

            if (! is_string($text) || $text === '' || $validator->errors()->has($field)) {
                continue;
            }

            if (AdText::hasContact($text, $short)) {
                $validator->errors()->add($field, __('service_providers.errors.contact'));
            } elseif (($word = AdText::banned($text)) !== null) {
                $validator->errors()->add($field, __('service_providers.errors.banned', ['word' => $word]));
            }
        }
    }
}
