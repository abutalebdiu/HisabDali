<?php

namespace App\Modules\Ai\Models;

use App\Models\Business;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M36.07 AI usage of one business in one month (ai_usage_monthly). Added by
 * hand. Changed only by AiUsage with single-row relative UPDATEs (the
 * reservation is atomic, FR-M36.07-02); read by the panel and admin pages.
 */
class AiUsageMonth extends Model
{
    use HasUuids;

    protected $table = 'ai_usage_monthly';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'month' => 'date',
            'requests' => 'integer',
            'requests_failed' => 'integer',
            'requests_blocked' => 'integer',
            'limit_requests' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_usd' => 'decimal:6',
            'cost_paisa' => 'integer',
            'warned_80_at' => 'datetime',
            'warned_100_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
