<?php

namespace App\Modules\FarmKnowledge\Support;

use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * M27.03 Checked entries for the other parts (pictures of crops, questions to an expert, records of animals).
 * Only what is published and not outdated comes out of here. Added by hand (batch 25).
 */
final class Knowledge
{
    /** At most so many answers are offered to the AI for one crop. */
    private const MENU_MAX = 60;

    /** @return Collection<int, KnowledgeEntry> */
    public static function published(string $subject, ?string $cropId = null): Collection
    {
        return KnowledgeEntry::query()->with(['crops', 'photos', 'treatments'])->fresh()->where('subject', $subject)
            ->when($cropId !== null, fn ($q) => $q->whereHas('crops', fn ($c) => $c->whereKey($cropId)))
            ->orderBy('name_bn')->orderBy('id')->get();
    }

    /** The entry of this id; the id of an older version gives the version shown now, so an old link never tells an old dose. */
    public static function find(string $entryId): ?KnowledgeEntry
    {
        if (! Str::isUuid($entryId)) {
            return null;
        }

        $key = KnowledgeEntry::query()->whereKey($entryId)->value('key');

        return $key === null ? null : self::byKey((string) $key);
    }

    public static function byKey(string $key, ?string $cropId = null): ?KnowledgeEntry
    {
        return KnowledgeEntry::query()->with(['crops', 'photos', 'treatments'])->fresh()->where('key', $key)
            ->when($cropId !== null, fn ($q) => $q->whereHas('crops', fn ($c) => $c->whereKey($cropId)))
            ->first();
    }

    /** The short list the AI may choose from: no doses, no treatments. @return list<array{key: string, name: string, signs: string}> */
    public static function menu(string $cropId): array
    {
        return KnowledgeEntry::query()->fresh()->where('subject', 'crop')->whereHas('crops', fn ($c) => $c->whereKey($cropId))
            ->orderBy('key')->limit(self::MENU_MAX)->get()
            ->map(fn (KnowledgeEntry $e) => ['key' => $e->key, 'name' => $e->name_en.' ('.$e->name_bn.')', 'signs' => $e->shortSigns(300)])
            ->values()->all();
    }
}
