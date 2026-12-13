<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Platform settings the HisabDali admin changes from /admin/settings
 * (M32 platform settings). One row per group, such as "shop.rules";
 * the value is a JSON object read through App\Modules\Settings\ShopRules.
 */
class Setting extends Model
{
    protected $table = 'settings';

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'array'];
    }
}
