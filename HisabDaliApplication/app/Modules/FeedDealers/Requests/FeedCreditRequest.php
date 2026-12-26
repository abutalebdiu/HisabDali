<?php

namespace App\Modules\FeedDealers\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\FeedDealers\Support\FeedOnCredit;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;
use Illuminate\Validation\Rule;

/** M57.06 Bags on credit from a dealer. Added by hand (batch 35). */
class FeedCreditRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The controller looks who may write into the store and who to a flock.
        return true;
    }

    protected function numericFields(): array
    {
        return ['bags', 'bag_kg', 'rate'];
    }

    protected function textFields(): array
    {
        return ['item_name', 'note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->merge(['done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : $this->input('done_on')]);
    }

    public function rules(): array
    {
        $flock = $this->input('to') === 'flock';
        $feed = $flock || $this->input('kind') === 'feed';

        return [
            'form_key' => ['required', 'uuid'],
            'to' => ['required', ...FieldRules::oneOf(['store', 'flock'])],
            'kind' => ['required', ...FieldRules::oneOf($flock ? ['feed'] : array_keys(FeedOnCredit::KINDS))],
            'batch_id' => $flock ? ['required', 'uuid'] : ['exclude'],
            'item_id' => ['nullable', $flock ? 'sometimes' : 'required_without:item_name', 'uuid', Rule::exists('items', 'id')->where('business_id', CurrentBusiness::id())],
            'item_name' => ['nullable', 'min:2', ...FieldRules::shortText(100)],
            'bags' => ['required', ...FieldRules::quantity(), 'gt:0', 'max:99999'],
            'bag_kg' => $feed ? ['required', ...FieldRules::quantity(), 'gt:0', 'max:1000'] : ['exclude'],
            'rate' => ['required', ...FieldRules::money()],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'note' => ['nullable', ...FieldRules::shortText(300)],
        ];
    }

    public function messages(): array
    {
        return ['item_id.required_without' => __('feed_dealers.errors.item'), 'kind.in' => __('feed_dealers.errors.flock_feed')];
    }

    public function attributes(): array
    {
        return array_map(strval(...), (array) __('feed_dealers.feed.fields'));
    }
}
