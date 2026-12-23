<?php

namespace App\Modules\ServiceProviders\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Ledger\Support\Money;
use App\Modules\ServiceCatalog\Models\ServiceItem;
use App\Modules\ServiceCatalog\Support\Catalog;
use App\Modules\ServiceProviders\Models\Provider;
use App\Modules\ServiceProviders\Support\Offers;
use App\Modules\ServiceProviders\Support\Providers;
use App\Support\Access\CurrentBusiness;
use App\Support\FieldRules;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/** M81.02 Many services and prices in one form: offers[<service>][on|visit|note], prices[<option>]. What is not in the catalogue is left out. Added by hand (batch 22). */
class ProviderPricesRequest extends FormRequest
{
    use ChecksPublicWords;

    private ?Collection $items = null;

    private ?Provider $provider = null;

    public function authorize(): bool
    {
        abort_if($this->provider() === null, 404);

        return true;
    }

    protected function numericFields(): array
    {
        return ['offers.*.visit', 'prices.*'];
    }

    protected function textFields(): array
    {
        return ['offers.*.note'];
    }

    public function rules(): array
    {
        return [
            'offers' => ['nullable', 'array', 'max:500'],
            'offers.*' => ['array'],
            'offers.*.on' => ['nullable', 'in:0,1'],
            'offers.*.visit' => ['nullable', ...FieldRules::moneyOrZero()],
            'offers.*.note' => ['nullable', ...FieldRules::shortText(250)],
            'prices' => ['nullable', 'array', 'max:2000'],
            'prices.*' => ['nullable', ...FieldRules::money()],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $this->checkWords($validator, collect(array_keys((array) $this->input('offers')))->mapWithKeys(fn ($id) => ['offers.'.$id.'.note' => false])->all());

            foreach (Offers::check($this->provider(), $this->items(), $this->rows()) as $field => $message) {
                $validator->errors()->add($field, $message);
            }
        }];
    }

    public function provider(): ?Provider
    {
        return $this->provider ??= Providers::of(CurrentBusiness::get());
    }

    /** @return Collection<int, ServiceItem> */
    public function items(): Collection
    {
        return $this->items ??= Catalog::items();
    }

    /** Only services whose block was on the form. @return array<string, array{on: bool, visit_paisa: ?int, note: ?string, prices: array<string, int>}> as Offers::save() takes it */
    public function rows(): array
    {
        $rows = [];
        $paisa = fn (mixed $v): ?int => is_scalar($v) && (string) $v !== '' ? Money::toPaisa((string) $v) : null;

        foreach ($this->items() as $item) {
            $given = $this->input('offers.'.$item->getKey());

            if (! is_array($given)) {
                continue;
            }

            $prices = [];
            foreach ($item->options as $option) {
                if (($one = $paisa($this->input('prices.'.$option->getKey()))) !== null) {
                    $prices[(string) $option->getKey()] = $one;
                }
            }

            $rows[(string) $item->getKey()] = ['on' => (string) ($given['on'] ?? '0') === '1', 'visit_paisa' => $paisa($given['visit'] ?? null), 'note' => ($given['note'] ?? null) ?: null, 'prices' => $prices];
        }

        return $rows;
    }

    public function attributes(): array
    {
        return ['prices.*' => __('service_providers.fields.price'), 'offers.*.visit' => __('service_providers.fields.visit'), 'offers.*.note' => __('service_providers.fields.note')];
    }
}
