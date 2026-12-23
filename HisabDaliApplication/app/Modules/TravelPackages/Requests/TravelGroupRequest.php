<?php

namespace App\Modules\TravelPackages\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\TravelPackages\Models\TravelPrice;
use App\Modules\TravelPackages\Support\TravelSettings;
use App\Support\FieldRules;

/** M44.01 A group: days, seats and its prices; an empty row of prices is left out. Added by hand (batch 27). */
class TravelGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['seats', 'prices.*.price'];
    }

    protected function textFields(): array
    {
        return ['name', 'notes', 'gather_place', 'prices.*.name'];
    }

    protected function prepareForValidation(): void
    {
        $rows = array_filter((array) $this->input('prices', []), fn ($row) => is_array($row) && (filled($row['price'] ?? null) || filled($row['name'] ?? null)));
        $this->merge(['prices' => array_values($rows)]);
        parent::prepareForValidation();
    }

    public function rules(): array
    {
        $day = ['date_format:Y-m-d', 'after_or_equal:2020-01-01', 'before_or_equal:2100-12-31'];

        return [
            'form_key' => ['nullable', 'uuid'],
            'name' => ['required', 'min:2', ...FieldRules::shortText(120)],
            'departs_on' => ['required', ...$day],
            'returns_on' => ['required', ...$day, 'after_or_equal:departs_on'],
            'seats' => ['required', ...FieldRules::count(...TravelSettings::get('seats'))],
            'book_until' => ['nullable', ...$day, 'before_or_equal:departs_on'],
            'booking_open' => ['nullable', 'boolean'],
            'notes' => ['nullable', ...FieldRules::shortText(500)],
            // M44.06 (batch 28): when and where the group comes together, on the day of departure or a few days before.
            'gather_at' => ['nullable', 'date_format:Y-m-d\TH:i', function (string $attribute, mixed $value, \Closure $fail) {
                $from = \Illuminate\Support\Carbon::canBeCreatedFromFormat((string) $this->input('departs_on'), 'Y-m-d') ? \Carbon\CarbonImmutable::parse($this->input('departs_on')) : null;
                $most = (int) TravelSettings::get('gather_before');

                if ($from !== null && (substr((string) $value, 0, 10) > $from->toDateString() || substr((string) $value, 0, 10) < $from->subDays($most)->toDateString())) {
                    $fail(__('travel_reminders.group_fields.too_far', ['n' => \App\Support\Display::number($most)]));
                }
            }],
            'gather_place' => ['nullable', ...FieldRules::shortText(120)],
            'prices' => ['array', 'max:'.(int) TravelSettings::get('max_prices')],
            'prices.*.id' => ['nullable', 'uuid'],
            'prices.*.name' => ['nullable', ...FieldRules::shortText(80)],
            'prices.*.for_whom' => ['required', ...FieldRules::oneOf(TravelPrice::FOR)],
            'prices.*.no_seat' => ['nullable', 'boolean'],
            'prices.*.price' => ['required', ...FieldRules::money()],
        ];
    }

    /** As Groups::create() and update() take it. @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();

        return [
            'booking_open' => (bool) ($data['booking_open'] ?? false), 'gather_at' => \App\Modules\TravelReminders\Support\Gather::moment($data['gather_at'] ?? null),
            'prices' => array_map(fn (array $row) => ['id' => $row['id'] ?? null, 'name' => $row['name'] ?? null, 'for_whom' => $row['for_whom'], 'takes_seat' => ! ($row['no_seat'] ?? false), 'price_paisa' => Money::toPaisa((string) $row['price'])], $data['prices'] ?? []),
        ] + $data;
    }

    public function attributes(): array
    {
        return (array) __('travel_packages.group_fields') + ['gather_at' => __('travel_reminders.group_fields.gather_at'), 'gather_place' => __('travel_reminders.group_fields.gather_place')] + ['prices.*.name' => __('travel_packages.group_fields.price_name'), 'prices.*.price' => __('travel_packages.group_fields.price'), 'prices.*.for_whom' => __('travel_packages.group_fields.for_whom')];
    }
}
