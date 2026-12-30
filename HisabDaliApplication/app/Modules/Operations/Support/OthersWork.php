<?php

namespace App\Modules\Operations\Support;

use App\Models\Operation;
use App\Modules\ConProjects\Support\OwnSites;
use App\Modules\FreeProjects\Support\Projects as FreeProjects;
use App\Support\Access\CurrentBusiness;

/**
 * With "own sites only" (contractor) or "own projects only" (agency) the
 * name of somebody else's project also stands in words written long ago:
 * notes of a voucher, a line of the journal, the change log. Such words are
 * shown without it. Everybody else: nothing changes. Added by hand (batch 51).
 */
final class OthersWork
{
    /** Names the reader may not be told, longest first. @return list<string> */
    public static function names(): array
    {
        $business = CurrentBusiness::get();
        $member = (string) CurrentBusiness::membership()?->getKey();

        if ($business === null || $member === '' || (! OwnSites::only((string) $business->getKey()) && ! FreeProjects::limited($business))) {
            return [];
        }

        $id = (string) $business->getKey();

        return once(function () use ($id, $member) {
            $all = Operation::query()->withoutGlobalScope('business')->withTrashed()->where('business_id', $id)->whereIn('operation_type', [Operation::PROJECT, Operation::FREELANCE]);
            $seen = (clone $all)->tap(fn ($q) => OwnSites::operations($q, $id))->tap(fn ($q) => FreeProjects::operations($q))->pluck('title')->all();

            return $member === '' ? [] : $all->pluck('title')->filter(fn ($t) => mb_strlen((string) $t) > 2 && ! in_array($t, $seen, true))->unique()->sortByDesc(fn ($t) => mb_strlen((string) $t))->values()->all();
        });
    }

    /** The words of a voucher for its pages and its print; only the model in hand changes. */
    public static function voucher(\App\Models\Voucher $voucher): \App\Models\Voucher
    {
        if (self::names() !== []) {
            $voucher->setAttribute('notes', self::clean($voucher->notes))->setAttribute('reversal_reason', self::clean($voucher->reversal_reason));
            $voucher->relationLoaded('lines') && $voucher->lines->each(fn ($line) => $line->setAttribute('description', self::clean($line->description)));
        }

        return $voucher;
    }

    /** The same for an entry of the journal and its lines. */
    public static function entry(\App\Models\JournalEntry $entry): \App\Models\JournalEntry
    {
        if (self::names() !== []) {
            $entry->setAttribute('description', self::clean($entry->description))->setAttribute('reason', self::clean($entry->reason));
            $entry->relationLoaded('lines') && $entry->lines->each(fn ($line) => $line->setAttribute('description', self::clean($line->description)));
        }

        return $entry;
    }

    public static function clean(?string $text): ?string
    {
        return $text === null || $text === '' || ($names = self::names()) === [] ? $text : str_replace($names, (string) __('operations.not_yours'), $text);
    }
}
