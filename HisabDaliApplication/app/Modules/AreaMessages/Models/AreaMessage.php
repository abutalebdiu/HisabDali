<?php

namespace App\Modules\AreaMessages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M22.05 One message to everybody in a place: draft → asked (waits for a
 * second admin) → approved (waits for its time) → sending → done; stopped
 * midway and going on, or cancelled. Made and changed only by AreaMessages
 * and AreaSender. Added by hand (batch 18).
 */
class AreaMessage extends Model
{
    use HasUuids;

    public const IMPORTANT = 'important';

    public const NEWS = 'news';

    public const KINDS = [self::IMPORTANT, self::NEWS];

    public const COUNTRY = 'country';

    /** Levels of M03 a message can go to, with everything below. */
    public const LEVELS = ['division', 'district', 'upazila', 'union'];

    public const EVERYONE = 'everyone';

    public const OWNERS = 'owners';

    public const BUYERS = 'buyers';

    public const WHO = [self::EVERYONE, self::OWNERS, self::BUYERS];

    public const DRAFT = 'draft';

    public const ASKED = 'asked';

    public const APPROVED = 'approved';

    public const SENDING = 'sending';

    public const STOPPED = 'stopped';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    public const STATES = [self::ASKED, self::DRAFT, self::APPROVED, self::SENDING, self::STOPPED, self::DONE, self::CANCELLED];

    protected $table = 'area_messages';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'level' => self::COUNTRY, 'who' => self::EVERYONE, 'by_sms' => false, 'at_night' => false];

    protected function casts(): array
    {
        return [
            'business_types' => 'array', 'expected' => 'array', 'figures' => 'array', 'by_sms' => 'boolean', 'at_night' => 'boolean',
            'send_at' => 'datetime', 'asked_at' => 'datetime', 'approved_at' => 'datetime', 'stopped_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime',
        ];
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(title_bn) like ?', [$like])->orWhereRaw('lower(title_en) like ?', [$like])
            ->orWhereRaw('lower(place_bn) like ?', [$like])->orWhereRaw('lower(place_en) like ?', [$like]));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by');
    }

    public function asker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function stopper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public function isNews(): bool
    {
        return $this->kind === self::NEWS;
    }

    public function isEditable(): bool
    {
        return $this->state === self::DRAFT;
    }

    /** The words in a language; Bangla where the English is not there. */
    public function text(string $field, string $locale): string
    {
        return (string) ($locale === 'en' && filled($this->{$field.'_en'}) ? $this->{$field.'_en'} : $this->{$field.'_bn'});
    }

    public function placeLabel(): string
    {
        return $this->level === self::COUNTRY ? (string) __('area_messages.country') : $this->text('place', app()->getLocale());
    }

    public function auditType(): string
    {
        return 'area_message';
    }

    public function auditLabel(): string
    {
        return (string) $this->title_bn;
    }
}
