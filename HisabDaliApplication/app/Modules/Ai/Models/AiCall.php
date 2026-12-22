<?php

namespace App\Modules\Ai\Models;

use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M36.01 One AI call in the log (ai_calls, the stand-in for ai_requests).
 * Added by hand. Written only by AiGateway; read by the admin call list,
 * the usage pages and M36.02/M36.08 (by id, AiResult::$callId).
 * Holds masked text only (FR-M36.01-07). Not scoped to the open business:
 * read it with an explicit business_id.
 */
class AiCall extends Model
{
    use HasUuids;

    public const OK = 'ok';

    public const FAILED = 'failed';

    public const BLOCKED = 'blocked_limit';

    public const STATUSES = [self::OK, self::FAILED, self::BLOCKED];

    protected $table = 'ai_calls';

    protected $guarded = ['id'];

    protected $attributes = [
        'masked_counts' => '{}',
        'input_tokens' => 0,
        'output_tokens' => 0,
        'cost_paisa' => 0,
        'refunded' => false,
    ];

    protected function casts(): array
    {
        return [
            'prompt_version' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'cost_usd' => 'decimal:6',
            'cost_paisa' => 'integer',
            'latency_ms' => 'integer',
            'refunded' => 'boolean',
            'masked_counts' => \App\Support\Casts\JsonObject::class,
            'month' => 'date',
            'text_purged_at' => 'datetime',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prompt(): BelongsTo
    {
        return $this->belongsTo(AiPrompt::class, 'prompt_id');
    }

    public function promptLabel(): ?string
    {
        return $this->prompt_key ? $this->prompt_key.'@'.$this->prompt_version : null;
    }
}
