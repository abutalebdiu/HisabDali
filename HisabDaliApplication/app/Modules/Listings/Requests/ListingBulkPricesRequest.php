<?php

namespace App\Modules\Listings\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\Listings\Models\OnlineListingVariant;
use App\Modules\Listings\Support\ListingSettings;
use App\Modules\OnlineStock\Models\OnlineAllotment;
use App\Modules\OnlineStock\Support\OnlineMath;
use App\Modules\Stock\Support\Num;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * M15.10 Prices and online quantities of one page of online products, by
 * the id of the row (OnlineListingVariant). Each row also sends what the
 * page showed (was_*), so only what the person changed is saved: an order
 * that took goods in the meantime is not undone by a new price. Bangla
 * digits are accepted. Added by hand (batch 12).
 */
class ListingBulkPricesRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may send this form is checked on the route (permission middleware).
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.price', 'rows.*.online_qty', 'rows.*.safety', 'rows.*.was_price', 'rows.*.was_qty', 'rows.*.was_safety'];
    }

    public function rules(): array
    {
        $qty = ['nullable', 'numeric', 'decimal:0,3', 'min:0', 'max:99999999999.999'];

        return [
            'rows' => ['required', 'array', 'max:'.(int) ListingSettings::get('bulk_max')],
            'rows.*' => ['array'],
            'rows.*.price' => ['nullable', ...FieldRules::money()],
            'rows.*.was_price' => ['nullable', ...FieldRules::moneyOrZero()],
            'rows.*.mode' => ['nullable', ...FieldRules::oneOf(OnlineAllotment::MODES)],
            'rows.*.was_mode' => ['nullable', ...FieldRules::oneOf(OnlineAllotment::MODES)],
            'rows.*.online_qty' => $qty,
            'rows.*.safety' => $qty,
            'rows.*.was_qty' => $qty,
            'rows.*.was_safety' => $qty,
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                foreach (array_keys((array) $this->input('rows')) as $id) {
                    if (! Str::isUuid((string) $id)) {
                        $validator->errors()->add('rows', __('listing_bulk.errors.none_changed'));

                        return;
                    }
                }

                $stock = array_filter($this->changes(), fn (array $c) => isset($c['mode']));

                foreach ($stock as $id => $change) {
                    if ($change['mode'] === OnlineMath::FIXED && Num::parse($change['online_qty'], Num::QTY) <= 0 && $this->input("rows.{$id}.was_mode") !== OnlineMath::FIXED) {
                        $validator->errors()->add("rows.{$id}.online_qty", __('online_stock.errors.qty_required'));
                    }
                }

                $this->oneRowPerItem($validator, array_map(strval(...), array_keys($stock)));
            },
        ];
    }

    /**
     * What the person changed; the online quantity only for people who may
     * change the online stock (M09.05).
     *
     * @return array<string, array{price?: ?string, mode?: string, online_qty?: ?string, safety?: ?string}> by row id, for Listings::bulkUpdate
     */
    public function changes(): array
    {
        $mayStock = Access::allows('core.inventory.online.update');
        $out = [];

        foreach ((array) $this->input('rows') as $id => $row) {
            $change = [];
            $paisa = fn (mixed $price) => filled($price) ? Money::toPaisa((string) $price) : null;

            if (array_key_exists('price', $row) && $paisa($row['price']) !== $paisa($row['was_price'] ?? null)) {
                $change['price'] = filled($row['price']) ? (string) $row['price'] : null;
            }

            if ($mayStock && filled($row['mode'] ?? null)
                && $this->stock((string) $row['mode'], $row['online_qty'] ?? null, $row['safety'] ?? null) !== $this->stock((string) ($row['was_mode'] ?? OnlineMath::OFF), $row['was_qty'] ?? null, $row['was_safety'] ?? null)) {
                $change += ['mode' => (string) $row['mode'], 'online_qty' => (string) ($row['online_qty'] ?? ''), 'safety' => (string) ($row['safety'] ?? '')];
            }

            if ($change !== []) {
                $out[(string) $id] = $change;
            }
        }

        return $out;
    }

    /** Only the number the mode uses counts. @return array{0: string, 1: int} */
    private function stock(string $mode, mixed $qty, mixed $safety): array
    {
        return [$mode, match ($mode) {
            OnlineMath::FIXED => Num::parse((string) $qty, Num::QTY),
            OnlineMath::SHARED => Num::parse((string) $safety, Num::QTY),
            default => 0,
        }];
    }

    /**
     * A product sold in two units (kg and sack) has one online quantity, and
     * both rows show it. Changed in both, nobody knows which is meant.
     *
     * @param  list<string>  $ids
     */
    private function oneRowPerItem(Validator $validator, array $ids): void
    {
        if (count($ids) < 2) {
            return;
        }

        $seen = [];

        foreach (OnlineListingVariant::withoutGlobalScope('business')->where('business_id', CurrentBusiness::id())->whereKey($ids)->with('listing:id,stock_location_id')->orderBy('id')->get() as $variant) {
            $key = $variant->item_id.'|'.$variant->listing?->stock_location_id;

            if (isset($seen[$key])) {
                $validator->errors()->add('rows.'.$variant->id.'.online_qty', __('listing_bulk.errors.same_item'));
            }

            $seen[$key] = true;
        }
    }

    public function attributes(): array
    {
        return [
            'rows' => __('listing_bulk.prices.title'),
            'rows.*.price' => __('listing_bulk.prices.price'),
            'rows.*.mode' => __('listing_bulk.prices.mode'),
            'rows.*.online_qty' => __('listing_bulk.prices.online_qty'),
            'rows.*.safety' => __('listing_bulk.prices.safety'),
        ];
    }
}
