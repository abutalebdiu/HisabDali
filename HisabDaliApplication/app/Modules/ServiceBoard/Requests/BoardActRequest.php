<?php

namespace App\Modules\ServiceBoard\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\ServiceBoard\Support\BoardRules;
use App\Support\FieldRules;

/** M81.15 Why an admin does something with a booking, or the words of a note; more time to answer also says how many minutes. Added by hand (batch 23). */
class BoardActRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['minutes'];
    }

    protected function textFields(): array
    {
        return ['reason', 'note'];
    }

    public function rules(): array
    {
        [$min, $max] = (array) BoardRules::get('words');

        return [$this->field() => ['required', 'string', 'min:'.$min, 'max:'.min(500, $max)]]
            + ($this->routeIs('admin.service_board.prolong') ? ['minutes' => ['required', ...FieldRules::oneOf(array_map(strval(...), (array) BoardRules::get('prolong')))]] : []);
    }

    /** A note has a box of its own: the page has several forms. */
    private function field(): string
    {
        return $this->routeIs('admin.service_board.note') ? 'note' : 'reason';
    }

    public function reason(): string
    {
        return (string) $this->validated($this->field());
    }

    public function attributes(): array
    {
        return ['reason' => __('service_board.fields.reason'), 'note' => __('service_board.fields.note'), 'minutes' => __('service_board.fields.minutes')];
    }
}
