<?php

namespace Tests\Feature;

use App\Support\OldInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** What comes back into a refused form: everything a form can show, and nothing it cannot (App\Support\OldInput, batch 33). */
class OldInputTest extends TestCase
{
    public function test_only_values_no_form_can_show_are_left_out(): void
    {
        $typed = ['name' => ['x' => 'y'], 'kind' => ['z'], 'day' => '2026-02-31', 'sum' => '৫০a', 'tags' => ['a', 'b'], 'rows' => [['n' => 'ক', 'sum' => ['x']], ['n' => 'খ', 'sum' => '5']], 'list' => 'zzz', 'free' => ['kept'], 'empty' => null, 'choice' => ['z'], 'choices' => ['z']];
        $rules = ['name' => ['required', 'string'], 'kind' => ['nullable', 'string', Rule::in(['a'])], 'day' => ['date_format:Y-m-d'], 'sum' => 'required|numeric', 'tags' => ['array'], 'tags.*' => ['string'], 'rows' => ['array', 'max:1'], 'rows.*.n' => ['string'], 'rows.*.sum' => ['numeric'], 'list' => ['array'], 'empty' => ['nullable', 'array'], 'choice' => ['nullable', Rule::in(['a'])], 'choices' => ['array', Rule::in(['a'])]];
        $request = Request::create('/x', 'POST', $typed);

        try {
            Validator::make($typed, $rules)->validate();
            $this->fail('Nothing was refused.');
        } catch (ValidationException $e) {
            $this->assertNull(OldInput::tidy($e, $request));
        }

        $this->assertSame(['day' => '2026-02-31', 'sum' => '৫০a', 'tags' => ['a', 'b'], 'rows' => [['n' => 'ক'], ['n' => 'খ', 'sum' => '5']], 'free' => ['kept'], 'empty' => null, 'choices' => ['z']], $request->input());
    }

    public function test_a_refusal_without_rules_keeps_what_was_typed(): void
    {
        $request = Request::create('/x', 'POST', ['a' => ['b']]);
        OldInput::tidy(ValidationException::withMessages(['a' => 'no']), $request);
        $this->assertSame(['a' => ['b']], $request->input());
    }
}
