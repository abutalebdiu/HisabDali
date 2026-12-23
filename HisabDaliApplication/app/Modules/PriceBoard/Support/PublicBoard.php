<?php

namespace App\Modules\PriceBoard\Support;

use App\Modules\MarketPrices\Models\PriceSubject;
use App\Modules\MarketPrices\Support\MarketNow;
use App\Modules\MarketPrices\Support\PriceBook;
use Illuminate\Support\Facades\Cache;

/**
 * M29.02 What the pages without an account show, kept for some minutes
 * (setting cache_minutes) as plain lists: no person asks the price tables
 * anew. Sums are "milli", names in both languages, days as Y-m-d; ages are
 * worked out when the page is made. Added by hand (batch 25).
 */
final class PublicBoard
{
    /** Things with a price in this district (null = the country). @return list<array<string, mixed>> */
    public static function list(?string $district): array
    {
        return self::keep('list|'.($district ?? ''), function () use ($district) {
            $out = [];

            foreach (Board::rows(PriceBook::subjects(), Place::district($district)) as $row) {
                if ($row->now !== null) {
                    $out[] = self::subject($row->subject) + ['low' => $row->now->low, 'high' => $row->now->high, 'kind' => $row->now->kind, 'area' => $row->now->area, 'day' => $row->now->day,
                        'markets' => $row->now->markets, 'checked' => $row->now->checked, 'week' => $row->changes[7] ?? null];
                }
            }

            return $out;
        });
    }

    /** One thing in this district, or null when there is no such thing on the list. @return array<string, mixed>|null */
    public static function one(string $key, ?string $district, int $days): ?array
    {
        $found = self::keep('one|'.$key.'|'.($district ?? '').'|'.$days, function () use ($key, $district, $days) {
            $subject = PriceSubject::query()->active()->where('key', $key)->first();

            if ($subject === null) {
                return [];
            }

            $place = Place::district($district);
            $row = Board::rows(PriceBook::subjects([(string) $subject->getKey()]), $place)[0];
            $now = $row->now;
            $trend = $now === null ? null : Trend::of((string) $subject->getKey(), $now->area, $place->idOf($now->area), $days, $now->kind);

            return ['subject' => self::subject($subject), 'now' => $now === null ? null : ['low' => $now->low, 'high' => $now->high, 'middle' => $now->middle, 'kind' => $now->kind, 'area' => $now->area, 'day' => $now->day, 'markets' => $now->markets, 'checked' => $now->checked],
                'changes' => $row->changes, 'from' => $trend?->from, 'to' => $trend?->to, 'days' => $trend->days ?? [],
                'markets' => $now === null ? [] : array_map(self::market(...), array_slice(PriceBook::markets((string) $subject->getKey(), $place->districtId, null, $now->kind), 0, 30))];
        });

        return $found === [] ? null : $found;
    }

    private static function subject(PriceSubject $s): array
    {
        return ['key' => $s->key, 'bn' => $s->name_bn, 'en' => $s->name_en, 'unit' => $s->unit, 'sort_of' => $s->sort_of];
    }

    private static function market(MarketNow $m): array
    {
        return ['bn' => $m->market->label('bn'), 'en' => $m->market->label('en'), 'place_bn' => $m->market->placeLabel('bn'), 'place_en' => $m->market->placeLabel('en'),
            'low' => $m->low, 'high' => $m->high, 'day' => $m->day, 'checked' => $m->checked];
    }

    private static function keep(string $key, callable $make): array
    {
        return Cache::remember('price_board|'.PriceBook::today().'|'.$key, now()->addMinutes(BoardSettings::get('cache_minutes')), $make);
    }
}
