<?php

namespace App\Modules\Rentals\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/**
 * M39.03 The small forms on the page of a rental. They stand on one page, so
 * the boxes of each begin with its name (receive_amount, back_amount …) and
 * a mistake shows in the form it was made in. The route says which form it
 * is. Added by hand (batch 24).
 */
class StepRequest extends FormRequest
{
    /** Which boxes each form has. */
    private const BOXES = [
        'receive' => ['amount', 'account', 'day', 'note', 'key'],
        'deposit' => ['amount', 'account', 'day', 'note', 'key'],
        'bill' => ['day', 'key'],
        'back' => ['taken', 'cash', 'account', 'day', 'note', 'key'],
        'refund' => ['amount', 'account', 'day', 'note', 'key'],
        'cost' => ['heading', 'amount', 'account', 'day', 'note', 'key'],
        'prolong' => ['to_at', 'rent', 'km'],
        'cancel' => ['reason', 'keep', 'now', 'account', 'day', 'key'],
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function form(): string
    {
        // panel.rentals.deposit_back is the form "back".
        $form = (string) last(explode('.', (string) $this->route()?->getName()));

        return $form === 'deposit_back' ? 'back' : $form;
    }

    protected function numericFields(): array
    {
        return array_map($this->box(...), ['amount', 'day', 'taken', 'cash', 'rent', 'km', 'keep']);
    }

    protected function textFields(): array
    {
        return array_map($this->box(...), ['note', 'reason']);
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge([$this->box('to_at') => BanglaInput::digits($this->input($this->box('to_at'))), $this->box('now') => $this->boolean($this->box('now'))]);
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $form = $this->form();
        $all = [
            'amount' => ['required', ...FieldRules::money()], 'account' => [in_array($form, ['back', 'cancel'], true) ? 'nullable' : 'required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'note' => ['nullable', ...FieldRules::shortText(120)], 'key' => ['required', 'uuid'],
            'taken' => ['nullable', ...FieldRules::moneyOrZero()], 'cash' => ['nullable', ...FieldRules::moneyOrZero()], 'heading' => ['required', 'uuid'],
            'to_at' => ['required', 'date_format:Y-m-d\TH:i'], 'rent' => ['nullable', ...FieldRules::money()], 'km' => ['nullable', ...FieldRules::count(0, 100000)],
            'reason' => ['required', 'string', 'min:'.$min, 'max:'.$max], 'keep' => ['nullable', ...FieldRules::moneyOrZero()], 'now' => ['boolean'],
        ];

        return collect(self::BOXES[$form] ?? [])->mapWithKeys(fn (string $b) => [$this->box($b) => $all[$b]])->all();
    }

    public function text(string $box): string
    {
        return (string) $this->validated($this->box($box));
    }

    public function paisa(string $box): ?int
    {
        return blank($this->validated($this->box($box))) ? null : Money::toPaisa($this->text($box));
    }

    public function box(string $name): string
    {
        return $this->form().'_'.$name;
    }

    public function attributes(): array
    {
        return collect((array) __('rentals.boxes'))->mapWithKeys(fn (string $words, string $b) => [$this->box($b) => $words])->all();
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.rentals.show', $this->route('rental')).'#'.$this->form();
    }
}
