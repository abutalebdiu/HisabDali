<?php

namespace App\Modules\MosquePublic\Models;

use App\Models\Concerns\BelongsToBusiness;
use App\Models\User;
use App\Modules\Committees\Support\Posts;
use App\Modules\MosquePublic\Support\Months;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * M48.06 One version of the public accounts of a month. Written by
 * Support\PublicAccounts only; the public page has no business open and reads
 * with withoutGlobalScope('business'). Added by hand (batch 30).
 */
class MosquePublicAccount extends Model
{
    use BelongsToBusiness;
    use HasUuids;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    /** A newer version of the same month was published. */
    public const REPLACED = 'replaced';

    /** Taken off the page, with a reason. */
    public const WITHDRAWN = 'withdrawn';

    /** A draft nobody wanted. */
    public const DROPPED = 'dropped';

    protected $table = 'mosque_public_accounts';

    protected $fillable = [];

    // Who gave stays out of every dump and every change log.
    protected $hidden = ['donors'];

    protected function casts(): array
    {
        return [
            'month' => 'date:Y-m-d', 'version' => 'integer', 'figures' => 'array', 'donors' => 'array', 'show_donors' => 'boolean', 'show_sums' => 'boolean',
            'prepared_at' => 'datetime', 'decided_on' => 'date:Y-m-d', 'posts' => 'array', 'published_at' => 'datetime', 'closed_at' => 'datetime',
        ];
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** "2026-11". */
    public function ym(): string
    {
        return $this->month->format('Y-m');
    }

    /** "নভেম্বর ২০২৬". */
    public function monthLabel(?string $locale = null): string
    {
        return Months::label($this->ym(), $locale);
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    public function isPublished(): bool
    {
        return $this->state === self::PUBLISHED;
    }

    /** Did strangers see other accounts of this month before? */
    public function isRevised(): bool
    {
        return self::query()->withoutGlobalScope('business')->where('business_id', $this->business_id)->where('month', $this->month->toDateString())
            ->where('version', '<', $this->version)->whereNotNull('published_at')->exists();
    }

    public function stateLabel(): string
    {
        return (string) __('mosque_public.states.'.$this->state);
    }

    /** "সভাপতি, সাধারণ সম্পাদক". */
    public function postsLabel(): string
    {
        return implode(', ', array_map(fn ($p) => Posts::label((string) $p), (array) $this->posts));
    }

    public function auditType(): string
    {
        return 'mosque_public_account';
    }

    public function auditLabel(): string
    {
        return $this->monthLabel('bn');
    }
}
