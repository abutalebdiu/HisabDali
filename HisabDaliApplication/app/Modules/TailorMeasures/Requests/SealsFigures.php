<?php

namespace App\Modules\TailorMeasures\Requests;

use App\Modules\TailorMeasures\Support\TypedFigures;
use Illuminate\Contracts\Validation\Validator;

/** M62.02 A form with measurements that was refused: they go into the session only sealed (TypedFigures). Added by hand (batch 37). */
trait SealsFigures
{
    protected function failedValidation(Validator $validator): void
    {
        // The request the refusal is made from, not this copy of it.
        TypedFigures::seal(request());

        parent::failedValidation($validator);
    }
}
