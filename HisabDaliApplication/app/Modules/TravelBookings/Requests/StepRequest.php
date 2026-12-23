<?php

namespace App\Modules\TravelBookings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Vouchers\Support\VoucherSettings;
use App\Support\FieldRules;

/**
 * M44.03 The small forms on the page of a booking. They stand on one page,
 * so the boxes of each begin with its name (receive_amount, back_keep …) and
 * a mistake shows in the form it was made in. The route says which form it
 * is. Added by hand (batch 27).
 */
class StepRequest extends FormRequest
{
    /** Which boxes each form has. */
    private const BOXES = [
        'receive' => ['amount', 'account', 'day', 'note', 'key'],
        'back' => ['back', 'keep', 'reason', 'account', 'day', 'key'],
        'cancel' => ['why'],
        'reverse' => ['why'],
        'seat' => ['over'],
    ];

    public function authorize(): bool
    {
        return true;
    }

    /** panel.travel_bookings.receive is the form "receive". */
    public function form(): string
    {
        return (string) last(explode('.', (string) $this->route()?->getName()));
    }

    protected function numericFields(): array
    {
        return array_map($this->box(...), ['amount', 'day', 'back', 'keep']);
    }

    protected function textFields(): array
    {
        return array_map($this->box(...), ['note', 'reason', 'why']);
    }

    public function rules(): array
    {
        [$min, $max] = VoucherSettings::range('reason');
        $all = [
            'amount' => ['required', ...FieldRules::money()], 'back' => ['nullable', ...FieldRules::moneyOrZero()], 'keep' => ['nullable', ...FieldRules::moneyOrZero()],
            'account' => [$this->form() === 'back' ? 'nullable' : 'required', 'uuid'], 'day' => ['required', ...FieldRules::businessDate()], 'note' => ['nullable', ...FieldRules::shortText(120)], 'reason' => ['nullable', ...FieldRules::shortText(150)],
            'key' => ['required', 'uuid'], 'why' => ['required', 'string', 'min:'.$min, 'max:'.$max], 'over' => ['nullable', 'boolean'],
        ];

        return collect(self::BOXES[$this->form()] ?? [])->mapWithKeys(fn (string $b) => [$this->box($b) => $all[$b]])->all();
    }

    public function text(string $box): string
    {
        return (string) $this->validated($this->box($box));
    }

    public function paisa(string $box): int
    {
        return blank($this->validated($this->box($box))) ? 0 : Money::toPaisa($this->text($box));
    }

    public function box(string $name): string
    {
        return $this->form().'_'.$name;
    }

    public function attributes(): array
    {
        return collect((array) __('travel_bookings.boxes'))->mapWithKeys(fn (string $words, string $b) => [$this->box($b) => $words])->all();
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.travel_bookings.show', $this->route('booking')).'#'.$this->form();
    }
}
