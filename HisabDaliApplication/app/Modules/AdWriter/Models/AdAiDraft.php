<?php

namespace App\Modules\AdWriter\Models;

use App\Support\Casts\JsonObject;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** M80.17 What the AI proposed for an ad, or for an answer in a talk about it. Written only by AdDrafts and AdReplies. Added by hand (batch 48). */
class AdAiDraft extends Model
{
    use HasUuids;

    public const WRITER = 'writer';

    public const REPLY = 'reply';

    public const WAITING = 'waiting';

    /** It stands on the form, the person has not saved the form yet. */
    public const PROPOSED = 'proposed';

    public const KEPT = 'kept';

    public const DROPPED = 'dropped';

    public const FAILED = 'failed';

    protected $table = 'ad_ai_drafts';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::WAITING, 'proposed' => '{}', 'filled' => '[]', 'open' => '[]', 'kept' => '{}', 'unsure' => '[]'];

    protected function casts(): array
    {
        return ['proposed' => JsonObject::class, 'kept' => JsonObject::class, 'filled' => 'array', 'open' => 'array', 'unsure' => 'array'];
    }

    /** The AI was asked and nothing came back in so long: the page went away in between. */
    public function isStuck(): bool
    {
        return $this->state === self::WAITING && $this->created_at->lt(now()->subMinutes(2));
    }

    /** What went wrong (lang ad_writer.no_ai.<error>), or null. */
    public function problem(): ?string
    {
        return match (true) {
            $this->state === self::FAILED => (string) $this->error,
            $this->isStuck() => 'failed',
            default => null,
        };
    }
}
