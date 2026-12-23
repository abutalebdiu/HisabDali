<?php

namespace App\Modules\AdSearches\Models;

use App\Modules\Classifieds\Models\AdCategory;
use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** M80.15 A search of the ads that somebody keeps. Written only by App\Modules\AdSearches\Support\AdSearches and AdSearchNews; pages ask AdSearches::mine(). Added by hand (batch 24). */
class AdSearch extends Model
{
    use HasUuids;

    /** In the next minutes, several ads in one notice; or once a day. */
    public const HOW = [self::NOW, self::DAILY];

    public const NOW = 'now';

    public const DAILY = 'daily';

    protected $table = 'ad_searches';

    protected $guarded = ['*'];

    protected $attributes = ['words' => '[]', 'districts' => '[]', 'same' => '{}', 'ranges' => '{}', 'is_on' => true, 'how' => self::NOW, 'with_sms' => false, 'verified' => false];

    protected function casts(): array
    {
        return [
            'query' => JsonObject::class, 'words' => 'array', 'districts' => 'array', 'same' => JsonObject::class, 'ranges' => JsonObject::class,
            'min_paisa' => 'integer', 'max_paisa' => 'integer', 'verified' => 'boolean', 'is_on' => 'boolean', 'with_sms' => 'boolean',
            'from_at' => 'datetime', 'visited_at' => 'datetime', 'warned_at' => 'datetime', 'ended_at' => 'datetime', 'told_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(AdCategory::class, 'ad_category_id');
    }
}
