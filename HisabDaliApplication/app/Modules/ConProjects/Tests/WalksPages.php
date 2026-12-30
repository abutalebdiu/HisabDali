<?php

namespace App\Modules\ConProjects\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Opens pages of the panel one by one as the person signed in and tells which of them hold a word they may not. Added by hand (batch 51). */
trait WalksPages
{
    /** Plain pages (no parameter) whose address after /panel/ matches. @return list<string> */
    protected function plainPages(string $pattern): array
    {
        return collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => in_array('GET', $r->methods(), true) && $r->parameterNames() === [] && preg_match('#^panel(/('.$pattern.')(/.*)?)?$#', $r->uri()) === 1)
            ->map(fn ($r) => '/'.$r->uri())->unique()->values()->all();
    }

    /** @param list<string> $links @param list<string> $words @return list<string> */
    protected function pagesThatName(array $links, array $words, int $least): array
    {
        $named = [];
        $opened = 0;

        foreach (array_unique($links) as $link) {
            $level = DB::transactionLevel();
            DB::beginTransaction();
            $answer = $this->get($link);
            while (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
            $opened += $answer->getStatusCode() === 200 ? 1 : 0;
            $this->assertLessThan(500, $answer->getStatusCode(), $link);
            $body = (string) ($answer->baseResponse instanceof StreamedResponse ? $answer->streamedContent() : $answer->getContent());
            foreach ($words as $word) {
                str_contains($body, $word) && $named[] = $link.' : '.$word;
            }
        }
        $this->assertGreaterThan($least, $opened);

        return $named;
    }
}
