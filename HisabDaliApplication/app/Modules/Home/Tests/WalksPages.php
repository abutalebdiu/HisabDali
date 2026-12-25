<?php

namespace App\Modules\Home\Tests;

use App\Modules\Sync\Support\SyncGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Opens every page of the panel as the person who is signed in, also the ones
 * with an id in the address, and says which of them hold a word that is not
 * for this person. Added by hand (batch 34).
 */
trait WalksPages
{
    /**
     * @param  array<string, list<string>>  $ids  name of the parameter in the address => ids to try
     * @param  list<string>  $also  queries to try on pages without a parameter
     * @return array<string, string> address => what came back; pages that say no are left out
     */
    protected function walk(array $ids, array $also = []): array
    {
        $seen = $broken = [];

        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'panel') || str_starts_with($route->uri(), 'panel/api')) {
                continue;
            }

            $addresses = [$route->uri()];

            foreach ($route->parameterNames() as $name) {
                $next = [];
                foreach ($addresses as $address) {
                    foreach ($ids[$name] ?? [] as $id) {
                        $next[] = preg_replace('/\{'.$name.'(:\w+)?\??\}/', $id, $address);
                    }
                }
                $addresses = $next;
            }

            $route->parameterNames() === [] && $addresses = [...$addresses, ...array_map(fn (string $q) => $route->uri().'?'.$q, $also)];

            foreach ($addresses as $address) {
                // Its own savepoint: a page that breaks the transaction must not take the next ones with it.
                $level = DB::transactionLevel();
                DB::beginTransaction();
                $response = $this->get('/'.$address);

                if ($response->getStatusCode() >= 500 && $response->getStatusCode() !== 503) {
                    $broken[] = $address.': '.mb_substr((string) $response->exception?->getMessage(), 0, 200);
                } elseif ($response->getStatusCode() === 200) {
                    $seen[$address] = self::text((string) ($response->baseResponse instanceof StreamedResponse || $response->baseResponse instanceof BinaryFileResponse ? $response->streamedContent() : $response->getContent()));
                }

                while (DB::transactionLevel() > $level) {
                    DB::rollBack();
                }
            }
        }

        $this->assertSame([], $broken);

        return $seen;
    }

    /** An Excel file is a zip: what stands in its sheets; anything else as it is. */
    private static function text(string $body): string
    {
        if (! str_starts_with($body, 'PK')) {
            return $body;
        }

        $path = tempnam(sys_get_temp_dir(), 'walk');
        file_put_contents($path, $body);
        $zip = new ZipArchive;
        $zip->open($path);
        $text = '';

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $text .= html_entity_decode((string) $zip->getFromIndex($i), ENT_QUOTES | ENT_XML1);
        }

        $zip->close();
        unlink($path);

        return $text;
    }

    /** What the phone would get, all of it as one text. */
    protected function phone(): string
    {
        $out = '';
        $query = [];

        for ($i = 0; $i < 20; $i++) {
            SyncGate::flush();
            $json = $this->getJson(route('panel.api_sync_pull', $query))->assertOk()->json();
            $out .= json_encode($json['changes'], JSON_UNESCAPED_UNICODE);

            if (! ($json['has_more'] ?? false)) {
                break;
            }
            $query = ['cursor' => $json['next_cursor']];
        }

        return $out;
    }

    /** @param array<string, string> $pages @param array<string, list<string>> $words what it is => the ways it is written @return list<string> */
    protected function leaks(array $pages, array $words): array
    {
        $out = [];

        foreach ($pages as $address => $html) {
            foreach ($words as $what => $ways) {
                foreach ($ways as $way) {
                    if (str_contains($html, $way)) {
                        $out[] = $what.' on '.preg_replace('/[0-9a-f]{8}-[0-9a-f-]{27}/', '#', $address);
                        break;
                    }
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** Every table of the database that holds one of these words in plain text. @param list<string> $words @return list<string> "table: word" */
    protected function readable(array $words): array
    {
        $out = [];

        foreach (DB::select("select table_name as name from information_schema.tables where table_schema = current_schema() and table_type = 'BASE TABLE' order by 1") as $table) {
            $rows = Ids::without(json_encode(DB::table($table->name)->get(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            foreach ($words as $word) {
                str_contains($rows, $word) && $out[] = $table->name.': '.$word;
            }
        }

        return $out;
    }

    /** A sum in the ways the pages, the files and the phone write it. @return list<string> */
    protected function sums(int $taka): array
    {
        $latin = number_format($taka);
        $bangla = strtr($latin, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);

        return [$latin, $bangla, (string) ($taka * 100)];
    }
}
