<?php

namespace App\Modules\SetOffs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\SetOffs\Support\SetOffs;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M57.06 How much of the goods and of each dadon is set off. Added by hand (batch 35). */
class SetOffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['goods', 'loans.*'];
    }

    protected function textFields(): array
    {
        return ['note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on')]);
    }

    public function rules(): array
    {
        return [
            'form_key' => ['required', 'uuid'],
            'party_id' => ['required', 'uuid', Rule::exists('parties', 'id')->where('business_id', CurrentBusiness::id())],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'goods' => ['nullable', ...FieldRules::moneyOrZero()],
            'loans' => ['nullable', 'array', 'max:'.SetOffs::LOANS_MAX],
            'loans.*' => ['nullable', ...FieldRules::moneyOrZero()],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function attributes(): array
    {
        return ['done_on' => __('set_offs.fields.done_on'), 'goods' => __('set_offs.fields.goods'), 'loans.*' => __('set_offs.fields.loan'), 'note' => __('set_offs.fields.note'), 'party_id' => __('set_offs.fields.party')];
    }

    /** @return array<string, mixed> as SetOffs::write() takes it */
    public function details(): array
    {
        $v = $this->validated();
        $paisa = fn (mixed $taka) => blank($taka) ? 0 : Money::toPaisa((string) $taka);

        return ['form_key' => strtolower((string) $v['form_key']), 'done_on' => (string) $v['done_on'], 'goods_paisa' => $paisa($v['goods'] ?? null), 'loans' => array_map($paisa, (array) ($v['loans'] ?? [])), 'note' => $v['note'] ?? null];
    }
}
