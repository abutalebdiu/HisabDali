<?php

namespace App\Modules\OnlineStock\Requests;

use App\Http\Requests\FormRequest;
use App\Modules\OnlineStock\Support\OnlineStockSettings;
use App\Support\FieldRules;

/** M09.05 The owner's rule: may the shop counter take goods given to online sale? Written by hand (batch 11). */
class OnlineShopRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Who may send this form is checked on the route (permission middleware).
        return true;
    }

    public function rules(): array
    {
        return ['shop_rule' => ['required', ...FieldRules::oneOf((array) OnlineStockSettings::get('shop_rules'))]];
    }

    public function attributes(): array
    {
        return ['shop_rule' => __('online_stock.rule_title')];
    }
}
