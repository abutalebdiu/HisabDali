<?php

namespace App\Modules\FarmKnowledge\Models;

use App\Models\Crop;
use App\Models\User;
use App\Modules\FarmKnowledge\Support\SearchText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * M27.03 One version of an entry about a disease, a pest or another harm. "key" is the same for all versions.
 * Written only by Support\Entries. Added by hand (batch 25).
 */
class KnowledgeEntry extends Model
{
    use HasUuids;

    public const DRAFT = 'draft';

    public const IN_CHECK = 'in_check';

    public const PUBLISHED = 'published';

    public const OUTDATED = 'outdated';

    public const WITHDRAWN = 'withdrawn';

    /** An older version, kept to be read by the admins. */
    public const REPLACED = 'replaced';

    public const STATES = [self::DRAFT, self::IN_CHECK, self::PUBLISHED, self::OUTDATED, self::WITHDRAWN, self::REPLACED];

    public const SHOWN = [self::PUBLISHED, self::OUTDATED];

    public const SUBJECTS = ['crop', 'animal', 'fish'];

    public const KINDS = ['disease', 'pest', 'nutrient', 'weather_harm', 'other'];

    public const ANIMALS = ['cow', 'buffalo', 'goat', 'sheep', 'hen', 'duck', 'pigeon', 'other'];

    /** Where the signs are seen, by subject. */
    public const PARTS = [
        'crop' => ['leaf', 'stem', 'root', 'flower', 'fruit', 'whole'],
        'animal' => ['behaviour', 'mouth', 'skin', 'leg', 'dung', 'breath', 'yield'],
        'fish' => ['swimming', 'body', 'gill', 'water'],
    ];

    protected $table = 'farm_knowledge_entries';

    protected $guarded = ['*'];

    protected $attributes = ['state' => self::DRAFT, 'version' => 1, 'rev' => 1, 'animal_kinds' => '[]', 'signs' => '{}', 'months' => '[]', 'sources' => '[]', 'writers' => '[]'];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'rev' => 'integer', 'animal_kinds' => 'array', 'signs' => 'array', 'months' => 'array', 'sources' => 'array', 'writers' => 'array',
            'sent_at' => 'datetime', 'checked_at' => 'datetime', 'published_at' => 'datetime', 'check_again_on' => 'date:Y-m-d', 'told_at' => 'datetime',
            'outdated_at' => 'datetime', 'withdrawn_at' => 'datetime',
        ];
    }

    public function crops(): BelongsToMany
    {
        return $this->belongsToMany(Crop::class, 'farm_knowledge_entry_crops', 'entry_id', 'crop_id')->orderBy('sort')->orderBy('name_bn');
    }

    public function treatments(): HasMany
    {
        return $this->hasMany(KnowledgeTreatment::class, 'entry_id')->orderBy('sort')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(KnowledgePhoto::class, 'entry_id')->orderBy('sort')->orderBy('id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(KnowledgeReport::class, 'entry_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by');
    }

    /** What farmers may read, the outdated ones too (these without doses). */
    public function scopeShown(Builder $query): Builder
    {
        return $query->whereIn('state', self::SHOWN);
    }

    /** Checked, and the day to check again has not passed. */
    public function scopeFresh(Builder $query): Builder
    {
        return $query->where('state', self::PUBLISHED)->where('check_again_on', '>=', self::today());
    }

    /** Every word must be somewhere in the names, local names, crops or signs. */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        foreach (SearchText::words($term) as $word) {
            $query->where('search_text', 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $query;
    }

    public static function today(): string
    {
        return now('Asia/Dhaka')->toDateString();
    }

    public function name(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_bn;
    }

    /** The name in the other language, for a small line under the title. */
    public function otherName(): string
    {
        return app()->getLocale() === 'en' ? $this->name_bn : $this->name_en;
    }

    /** Crops or kinds of animal in words. */
    public function forWhat(): string
    {
        return match ($this->subject) {
            'crop' => $this->crops->map(fn (Crop $c) => $c->label())->join(', '),
            'animal' => collect($this->animal_kinds)->map(fn (string $k) => (string) __('farm_knowledge.animals.'.$k))->join(', '),
            default => (string) __('farm_knowledge.subjects.fish'),
        };
    }

    public function kindLabel(): string
    {
        return (string) __('farm_knowledge.kinds.'.$this->kind);
    }

    /** Signs with words, in the order of the parts. @return array<string, string> */
    public function signList(): array
    {
        $list = [];
        foreach (self::PARTS[$this->subject] ?? [] as $part) {
            if (filled($this->signs[$part] ?? null)) {
                $list[$part] = (string) $this->signs[$part];
            }
        }

        return $list;
    }

    /** All signs in one line, cut to so many letters. */
    public function shortSigns(int $length = 160): string
    {
        return Str::limit((string) preg_replace('/\s+/u', ' ', implode('; ', $this->signList())), $length);
    }

    /** Must be checked again: marked so, or the day has passed and the nightly job has not run yet. */
    public function isOutdated(): bool
    {
        return $this->state === self::OUTDATED
            || ($this->state === self::PUBLISHED && $this->check_again_on !== null && $this->check_again_on->toDateString() < self::today());
    }

    public function isShown(): bool
    {
        return in_array($this->state, self::SHOWN, true);
    }

    /** Doses are told only while the entry is checked and not outdated. */
    public function mayShowDose(): bool
    {
        return $this->state === self::PUBLISHED && ! $this->isOutdated();
    }

    public function isWriting(): bool
    {
        return $this->state === self::DRAFT;
    }

    public function wroteIt(string $userId): bool
    {
        return in_array($userId, array_map(strval(...), (array) $this->writers), true);
    }

    public function stateNow(): string
    {
        return $this->isShown() && $this->isOutdated() ? self::OUTDATED : $this->state;
    }

    public function auditType(): string
    {
        return 'farm_knowledge';
    }

    public function auditLabel(): string
    {
        return $this->name_bn.' · '.$this->version;
    }
}
