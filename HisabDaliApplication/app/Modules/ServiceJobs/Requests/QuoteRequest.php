<?php

namespace App\Modules\ServiceJobs\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Items\Models\Item;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceBookings\Support\BookingRules;
use App\Modules\ServiceJobs\Support\Quotes;
use App\Modules\ServiceProviders\Models\ServiceRate;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * M81.07 The form of a quote. It works without javascript: every button sends
 * the whole form, and only "send" makes a quote. The others (one of the own
 * prices, a thing of the stock, search, more rows) put something into the
 * rows, and the page comes back with what was typed. Rows without a name and
 * a price are left out. Added by hand (batch 23).
 */
class QuoteRequest extends FormRequest
{
    private const FIELDS = ['kind', 'name', 'unit', 'qty', 'price', 'rate', 'item'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['lines.*.qty', 'lines.*.price'];
    }

    protected function textFields(): array
    {
        return ['lines.*.name', 'lines.*.unit', 'quote_note', 'find'];
    }

    /** A button that only fills in the form. */
    public function isDraft(): bool
    {
        return $this->input('do') !== 'send' || $this->filled('add_rate') || $this->filled('add_item');
    }

    public function rules(): array
    {
        return $this->isDraft() ? [] : [
            'form_key' => ['required', 'uuid'],
            'quote_note' => ['nullable', ...FieldRules::longText(500)],
            'lines' => ['nullable', 'array', 'max:'.((int) BookingRules::get('quote_lines') + 10)],
            'lines.*' => ['array'],
            'lines.*.kind' => ['nullable', ...FieldRules::oneOf(ServiceRate::KINDS)],
            'lines.*.name' => ['nullable', ...FieldRules::shortText(100)],
            'lines.*.unit' => ['nullable', ...FieldRules::shortText(30)],
            'lines.*.qty' => ['nullable', ...FieldRules::quantity(), 'max:99999'],
            'lines.*.price' => ['nullable', ...FieldRules::moneyOrZero(), 'max:10000000'],
            'lines.*.rate' => ['nullable', 'uuid'],
            'lines.*.item' => ['nullable', 'uuid'],
        ];
    }

    public function after(): array
    {
        return $this->isDraft() ? [] : [function (Validator $validator): void {
            $filled = 0;

            foreach ((array) $this->input('lines') as $i => $row) {
                [$name, $price] = is_array($row) ? [$row['name'] ?? null, $row['price'] ?? null] : [null, null];
                $filled += filled($name) ? 1 : 0;

                if (filled($name) && blank($price)) {
                    $validator->errors()->add('lines.'.$i.'.price', __('service_job.errors.line_price'));
                } elseif (blank($name) && filled($price)) {
                    $validator->errors()->add('lines.'.$i.'.name', __('service_job.errors.line_name'));
                }
            }

            $filled > 0 || $validator->errors()->isNotEmpty() || $validator->errors()->add('lines', __('service_job.errors.quote_empty'));
        }];
    }

    /** @return list<array{kind: string, name: string, unit: ?string, qty: string, unit_paisa: int, service_rate_id: ?string, item_id: ?string}> */
    public function lines(): array
    {
        // Somebody who may not see the stock cannot take from it either. With the stock switched off Quotes says so.
        $stock = Access::holds('core.inventory.item.view');

        return array_values(array_map(fn (array $r) => [
            'kind' => ($r['kind'] ?? null) ?: 'labour', 'name' => (string) $r['name'], 'unit' => ($r['unit'] ?? null) ?: null, 'qty' => (string) (($r['qty'] ?? null) ?: '1'), 'unit_paisa' => Money::toPaisa((string) $r['price']),
            'service_rate_id' => ($r['rate'] ?? null) ?: null, 'item_id' => $stock ? (($r['item'] ?? null) ?: null) : null,
        ], array_filter((array) $this->validated('lines'), fn ($r) => filled($r['name'] ?? null))));
    }

    /** What the page shows again after a button that only fills in. @return array<string, mixed> */
    public function draft(): array
    {
        $most = (int) BookingRules::get('quote_lines');
        $rows = [];

        foreach (array_slice((array) $this->input('lines'), 0, $most) as $row) {
            $rows[] = array_map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 100) : '', array_intersect_key(is_array($row) ? $row : [], array_flip(self::FIELDS)));
        }

        if (($new = $this->picked()) !== null) {
            $rows = self::put($rows, $new, $most);
        }
        if ($this->input('do') === 'more') {
            $rows = array_slice([...$rows, ['kind' => 'labour'], ['kind' => 'part'], ['kind' => 'part']], 0, $most);
        }

        $key = $this->input('form_key');
        $text = fn (string $k, int $max) => is_string($this->input($k)) ? mb_substr($this->input($k), 0, $max) : '';

        return ['lines' => $rows, 'quote_note' => $text('quote_note', 500), 'find' => $text('find', 60), 'form_key' => Str::isUuid($key) ? $key : (string) Str::uuid()];
    }

    /** The row of the button that was pressed: one of the own prices, or a thing of the stock at its sale price. @return array<string, string>|null */
    private function picked(): ?array
    {
        $business = CurrentBusiness::get();
        [$rate, $item] = [$this->input('add_rate'), $this->input('add_item')];

        if (Str::isUuid($rate) && ($row = ServiceRate::query()->where('service_provider_id', Providers::of($business)?->getKey())->find($rate)) !== null) {
            return ['kind' => $row->kind, 'name' => $row->name, 'unit' => (string) $row->unit, 'qty' => '1', 'price' => self::taka($row->price_paisa), 'rate' => (string) $row->getKey(), 'item' => ''];
        }
        if (Str::isUuid($item) && Access::allows('core.inventory.item.view') && Quotes::takesStock($business) && ($row = Quotes::items((string) $business->getKey())->with('baseUnit')->find($item)) !== null) {
            /** @var Item $row */
            return ['kind' => 'part', 'name' => mb_substr((string) $row->name, 0, 100), 'unit' => mb_substr((string) $row->baseUnit?->name_bn, 0, 30), 'qty' => '1', 'price' => $row->sell_price === null ? '' : self::taka(Money::toPaisa((string) $row->sell_price)), 'rate' => '', 'item' => (string) $row->getKey()];
        }

        return null;
    }

    /** Pressed again: one more of the same. Else the first empty row, or a new one. @param list<array<string, string>> $rows @param array<string, string> $new @return list<array<string, string>> */
    private static function put(array $rows, array $new, int $most): array
    {
        $by = $new['item'] !== '' ? 'item' : 'rate';

        foreach ($rows as $i => $row) {
            if (($row[$by] ?? '') === $new[$by] && filled($row['name'] ?? null)) {
                $rows[$i]['qty'] = ctype_digit((string) ($row['qty'] ?? '')) ? (string) ((int) $row['qty'] + 1) : ($row['qty'] ?? '1');

                return $rows;
            }
        }
        foreach ($rows as $i => $row) {
            if (blank($row['name'] ?? null) && blank($row['price'] ?? null)) {
                $rows[$i] = $new;

                return $rows;
            }
        }

        return count($rows) < $most ? [...$rows, $new] : $rows;
    }

    private static function taka(int $paisa): string
    {
        return $paisa % 100 === 0 ? (string) intdiv($paisa, 100) : Money::toTaka($paisa);
    }

    protected function getRedirectUrl(): string
    {
        return route('panel.service_bookings.show', (string) $this->route('number')).'#quote';
    }

    public function attributes(): array
    {
        return ['quote_note' => __('service_job.form.note'), 'lines.*.name' => __('service_job.form.name'), 'lines.*.unit' => __('service_job.form.unit'), 'lines.*.qty' => __('service_job.form.qty'), 'lines.*.price' => __('service_job.form.price'), 'lines.*.kind' => __('service_job.form.kind')];
    }
}
