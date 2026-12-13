<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizesBanglaInput;
use Illuminate\Foundation\Http\FormRequest as BaseFormRequest;

/**
 * Base class for every HisabDali form.
 *
 * Every form request extends this class instead of Laravel's, lists its
 * number, mobile and text fields, and builds its rules from
 * App\Support\FieldRules. See README "Form validation".
 */
abstract class FormRequest extends BaseFormRequest
{
    use NormalizesBanglaInput;
}
