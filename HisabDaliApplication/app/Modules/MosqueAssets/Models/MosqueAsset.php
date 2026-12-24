<?php

namespace App\Modules\MosqueAssets\Models;

use App\Models\Asset;
use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M48.07 What a mosque writes beside an asset of M33 (asset_id). Written only by Support\Register. Added by hand (batch 30). */
class MosqueAsset extends Model
{
    use BelongsToBusiness;

    /** Types with land papers and use; everything else is a thing that is counted. */
    public const PLACES = ['land', 'building', 'pond', 'store'];

    /** Types that can be added on the pages of the mosque. */
    public const TYPES = ['land', 'building', 'equipment', 'other'];

    public const CAME = ['waqf', 'bought', 'gift', 'other'];

    public const USES = ['mosque', 'graveyard', 'madrasa', 'rent', 'farming', 'empty', 'other'];

    public const CONDITIONS = ['good', 'repair', 'broken', 'not_found'];

    protected $table = 'mosque_assets';

    protected $primaryKey = 'asset_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['came_on' => 'date:Y-m-d', 'deed_on' => 'date:Y-m-d', 'rent_from' => 'date:Y-m-d', 'looked_on' => 'date:Y-m-d', 'rent_paisa' => 'integer', 'pieces' => 'integer'];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class)->withoutGlobalScope('business');
    }

    public static function isPlace(string $type): bool
    {
        return in_array($type, self::PLACES, true);
    }
}
