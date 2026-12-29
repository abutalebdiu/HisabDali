<?php

namespace App\Modules\WorkWages\Tests;

use Illuminate\Support\Facades\DB;

/** M70, M71, M72 Pages with many rows ask the database no more often than pages with a few. Added by hand (batch 42). */
trait CountsQueries
{
    /** @param list<string> $urls @return array<string, array<string, int>> address => query => how often */
    protected function queries(array $urls): array
    {
        $out = [];

        foreach ($urls as $url) {
            $this->get($url); // whatever is remembered between two pages
            DB::flushQueryLog();
            DB::enableQueryLog();
            $page = $this->get($url);
            $out[$url] = array_count_values(array_map(fn (array $q) => (string) preg_replace('/\((\?(, )?)+\)/', '(?)', $q['query']), DB::getQueryLog()));
            DB::disableQueryLog();
            $page->assertOk();
        }

        return $out;
    }

    /** @param list<string> $urls @param \Closure(): void $more writes many more rows */
    protected function asksNoMoreWith(array $urls, \Closure $more, int $slack = 3): void
    {
        $before = $this->queries($urls);
        $more();
        $bad = [];

        foreach ($this->queries($urls) as $url => $now) {
            if (array_sum($now) - array_sum($before[$url]) > $slack) {
                $grown = array_filter($now, fn (int $n, string $q) => $n > ($before[$url][$q] ?? 0) + 1, ARRAY_FILTER_USE_BOTH);
                arsort($grown);
                $bad[] = $url.': '.array_sum($before[$url]).' => '.array_sum($now).' '.implode(' || ', array_map(fn (string $q, int $n) => $n.'x '.mb_substr($q, 0, 260), array_slice(array_keys($grown), 0, 4), array_slice($grown, 0, 4)));
            }
        }

        $this->assertSame([], $bad);
    }
}
