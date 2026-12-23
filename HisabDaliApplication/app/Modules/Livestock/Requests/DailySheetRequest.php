<?php

namespace App\Modules\Livestock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\Livestock\Support\LivestockSettings;
use App\Modules\Livestock\Support\StockPick;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use App\Support\FieldRules;

/** M30.02 The sheet of a day; rows with nothing in them are left out. Added by hand (batch 25). */
class DailySheetRequest extends FormRequest
{
    private const FILLED = ['feed', 'morning', 'evening', 'good', 'broken', 'dead', 'note'];

    public function authorize(): bool
    {
        return true;
    }

    protected function numericFields(): array
    {
        return ['rows.*.feed', 'rows.*.morning', 'rows.*.evening', 'rows.*.good', 'rows.*.broken', 'rows.*.dead'];
    }

    protected function textFields(): array
    {
        return ['rows.*.note'];
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $rows = array_filter((array) $this->input('rows', []), fn ($r) => is_array($r) && array_filter(array_intersect_key($r, array_flip(self::FILLED)), 'filled') !== []);
        $this->merge(['rows' => $rows, 'done_on' => is_string($this->input('done_on')) ? trim((string) BanglaInput::digits($this->input('done_on'))) : null]);
    }

    public function rules(): array
    {
        $stock = StockPick::on(CurrentBusiness::get());
        $amount = ['nullable', ...FieldRules::quantity(), 'max:9999999'];
        $count = ['nullable', ...FieldRules::count(0, (int) LivestockSettings::get('heads_max'))];

        return [
            'form_key' => ['required', 'uuid'],
            'done_on' => ['required', ...FieldRules::businessDate()],
            'stock_location_id' => $stock ? ['nullable', 'uuid'] : ['exclude'],
            'rows' => ['present', 'array', 'max:'.(int) LivestockSettings::get('sheet_max')],
            'rows.*.item_id' => $stock ? ['nullable', 'uuid'] : ['exclude'],
            'rows.*.feed' => $amount, 'rows.*.morning' => $amount, 'rows.*.evening' => $amount,
            'rows.*.good' => $count, 'rows.*.broken' => $count, 'rows.*.dead' => $count,
            'rows.*.note' => ['nullable', ...FieldRules::longText(300)],
        ];
    }

    public function attributes(): array
    {
        $words = (array) __('livestock.fields');

        return $words + ['rows.*.feed' => $words['qty'], 'rows.*.morning' => $words['morning'], 'rows.*.evening' => $words['evening'], 'rows.*.good' => $words['good'], 'rows.*.broken' => $words['broken'], 'rows.*.dead' => $words['dead'], 'rows.*.note' => $words['note'], 'rows.*.item_id' => $words['item_id']];
    }
}
