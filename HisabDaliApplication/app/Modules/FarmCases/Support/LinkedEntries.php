<?php

namespace App\Modules\FarmCases\Support;

use App\Modules\FarmCases\Models\FarmCase;
use App\Modules\FarmCases\Models\FarmCaseMessage;
use App\Modules\FarmKnowledge\Models\KnowledgeEntry;
use App\Modules\FarmKnowledge\Support\Knowledge;
use Illuminate\Support\Collection;

/**
 * M27.04 The checked entries behind the answers as they are now: one that
 * was withdrawn or is being checked again is not in the list, so its dose is
 * not shown any more. Added by hand (batch 25).
 */
final class LinkedEntries
{
    /** @param Collection<int, FarmCaseMessage> $messages with entries @return array<string, KnowledgeEntry> by key */
    public static function of(FarmCase $case, Collection $messages): array
    {
        $entries = [];

        foreach ($messages->flatMap(fn (FarmCaseMessage $m) => $m->entries->pluck('entry_key'))->unique() as $key) {
            if (($entry = Knowledge::byKey((string) $key, (string) $case->crop_id)) !== null) {
                $entries[(string) $key] = $entry;
            }
        }

        return $entries;
    }
}
