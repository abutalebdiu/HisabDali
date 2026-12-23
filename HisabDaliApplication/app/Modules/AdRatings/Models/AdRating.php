<?php

namespace App\Modules\AdRatings\Models;

use App\Models\User;
use App\Modules\AdChats\Models\AdChat;
use App\Modules\Classifieds\Models\Ad;
use App\Support\BanglaInput;
use App\Support\Casts\JsonObject;
use App\Support\Site\Locations;
use App\Support\Site\SampleCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** M80.15 What one person thinks of the poster of an ad after they dealt with each other; made and moved only by App\Modules\AdRatings\Support\AdRatings. Never bound to a route. Added by hand (batch 24). */
class AdRating extends Model
{
    use HasUuids;

    /** What is asked with yes or no; none has to be answered. */
    public const WORDS = ['came', 'as_written', 'price', 'polite'];

    /** Why this person may give an opinion. */
    public const CHAT = 'chat';

    public const OFFER = 'offer';

    public const SOLD = 'sold';

    /** The only reasons one can be looked at and hidden for. Few stars are none. */
    public const REASONS = ['abuse', 'private', 'other_matter'];

    /** Hidden for one of these, the stars do not count: they are about something else. The others keep their stars in the average. */
    public const NOT_COUNTED = ['other_matter'];

    public const ASKED = 'open';

    public const KEPT = 'kept';

    public const HID = 'hidden';

    protected $table = 'ad_ratings';

    protected $guarded = ['*'];

    protected $attributes = ['words' => '{}'];

    protected function casts(): array
    {
        return [
            'stars' => 'integer', 'words' => JsonObject::class, 'written_at' => 'datetime', 'changed_at' => 'datetime', 'answered_at' => 'datetime',
            'reported_at' => 'datetime', 'hidden_at' => 'datetime', 'decided_at' => 'datetime',
        ];
    }

    public function ad(): BelongsTo
    {
        return $this->belongsTo(Ad::class);
    }

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AdChat::class, 'ad_chat_id');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'poster_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** What stood there before, the newest first; for HisabDali only. */
    public function versions(): HasMany
    {
        return $this->hasMany(AdRatingVersion::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /** By the title or number of the ad, the poster's name or the words. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes(mb_strtolower($term), '%_\\').'%';
        $number = '%'.addcslashes(mb_strtolower((string) BanglaInput::digits($term)), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->whereRaw('lower(ad_ratings.body) like ?', [$like])->orWhereRaw('lower(ad_ratings.subject) like ?', [$like])
            ->orWhereHas('ad', fn (Builder $a) => $a->whereRaw('lower(ads.number) like ?', [$number]))
            ->orWhereHas('poster', fn (Builder $u) => $u->whereRaw('lower(name) like ?', [$like])));
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    /** Its stars are in the average. */
    public function counts(): bool
    {
        return ! $this->isHidden() || ! in_array($this->hidden_reason, self::NOT_COUNTED, true);
    }

    /** "করিম, ঢাকা"; somebody whose account is gone is "একজন ক্রেতা". */
    public function personLabel(): string
    {
        $district = Locations::district($this->district);

        return collect([$this->shown_name !== '' ? $this->shown_name : __('ad_rating.somebody'), $district === null ? null : SampleCatalog::t($district)])->filter()->join(', ');
    }

    /** The answers in the order of WORDS. @return array<string, bool> */
    public function answers(): array
    {
        $words = (array) $this->words;

        return array_map(fn (string $w) => (bool) $words[$w], array_combine($has = array_values(array_filter(self::WORDS, fn (string $w) => isset($words[$w]))), $has));
    }

    public function auditType(): string
    {
        return 'ad_rating';
    }

    /** The number of the ad, never the words. */
    public function auditLabel(): string
    {
        return (string) ($this->ad?->number ?? '-');
    }
}
