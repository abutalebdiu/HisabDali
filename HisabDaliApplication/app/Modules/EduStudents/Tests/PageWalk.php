<?php

namespace App\Modules\EduStudents\Tests;

use App\Support\Access\Access;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * M72, M73, M74 Walks through the pages as a person does: from a few first
 * pages it opens every link, looks at each page of its own (words that are
 * missing or in the other language, long dashes) and asks whether whoever is
 * signed in may send every form that is shown. Added by hand (batch 43).
 */
trait PageWalk
{
    /**
     * @param  list<string>  $starts  addresses
     * @param  string  $own  pattern of the paths whose pages are looked at and followed; every other link is only opened
     * @param  list<string>  $names  names given in the test, left out of the look at the words
     * @return array{pages: int, faults: list<string>}
     */
    protected function walkPages(array $starts, string $own, string $locale = 'bn', array $names = [], int $most = 140): array
    {
        $todo = array_map(fn (string $u) => [$u, 'start'], $starts);
        [$seen, $faults, $pages, $shapes] = [[], [], 0, []];

        while ($todo !== [] && count($seen) < $most) {
            [$url, $from] = array_shift($todo);
            $url = strtok($url, '#');
            // One page of a kind with one kind of question is enough: ids are the same shape.
            $shape = preg_replace(['/[0-9a-f]{8}-[0-9a-f-]{27}/', '/=\d{4}-\d\d(-\d\d)?/', '/=\d+/'], ['ID', '=DAY', '=N'], $url);

            if (isset($seen[$url]) || ($shapes[$shape] ?? 0) >= 2) {
                continue;
            }

            $seen[$url] = true;
            $shapes[$shape] = ($shapes[$shape] ?? 0) + 1;
            $response = $this->withSession(['locale' => $locale])->get($url);
            $path = (string) parse_url($url, PHP_URL_PATH);

            if ($response->isRedirect()) {
                $todo[] = [(string) $response->headers->get('Location'), $url];

                continue;
            }

            if ($response->getStatusCode() !== 200) {
                $faults[] = $response->getStatusCode().' '.$path.' from '.$from.($response->exception ? ': '.$response->exception->getMessage() : '');

                continue;
            }

            if (preg_match($own, $path) !== 1 || ! str_contains((string) $response->headers->get('Content-Type'), 'html')) {
                continue;
            }

            $pages++;
            [$links, $said] = $this->lookAt((string) $response->getContent(), $locale, $names);
            array_push($faults, ...array_map(fn (string $f) => $path.': '.$f, $said));

            foreach ($links as $to) {
                str_starts_with($to, (string) config('app.url')) || str_starts_with($to, '/') || str_starts_with($to, 'http://localhost') ? $todo[] = [$to, $path] : null;
            }
        }

        return ['pages' => $pages, 'faults' => array_values(array_unique($faults))];
    }

    /** @param list<string> $names @return array{0: list<string>, 1: list<string>} links, faults */
    protected function lookAt(string $html, string $locale, array $names = []): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8">'.$html);
        $x = new DOMXPath($dom);
        $faults = $links = [];

        foreach (iterator_to_array($x->query('//script|//style|//template')) as $gone) {
            $gone->parentNode?->removeChild($gone);
        }

        foreach ($x->query('//a[@href]') as $a) {
            $href = $a->getAttribute('href');
            $href === '' || $href[0] === '#' || preg_match('/^(tel|mailto|sms|javascript|https:\/\/wa)/', $href) || $links[] = $href;
        }

        foreach ($x->query('//form[@action]') as $form) {
            /** @var DOMElement $form */
            $method = strtoupper($form->getAttribute('method') ?: 'GET');
            $spoof = $x->query('.//input[@name="_method"]', $form)->item(0);
            $method = $spoof instanceof DOMElement ? strtoupper($spoof->getAttribute('value')) : $method;

            try {
                $route = Route::getRoutes()->match(Request::create($form->getAttribute('action'), $method));
            } catch (\Throwable $e) {
                $faults[] = 'form goes nowhere: '.$method.' '.$form->getAttribute('action');

                continue;
            }

            foreach ($route->gatherMiddleware() as $rule) {
                if (is_string($rule) && str_starts_with($rule, 'permission:') && array_filter(explode(',', substr($rule, 11)), fn (string $k) => Access::allows($k)) === []) {
                    $faults[] = 'form he may not send: '.$route->getName();
                }
            }

            foreach ($x->query('.//input[not(@type="hidden") and not(@type="checkbox") and not(@type="radio") and not(@type="submit")]|.//select|.//textarea', $form) as $field) {
                $id = $field->getAttribute('id');
                $label = $field->getAttribute('aria-label') !== '' || ($id !== '' && $x->query('//label[@for="'.$id.'"]')->length > 0) || $x->query('ancestor::label', $field)->length > 0;
                $label || $faults[] = 'a field without a word beside it: '.$field->getAttribute('name');
            }
        }

        $ids = array_map(fn ($n) => $n->nodeValue, iterator_to_array($x->query('//main//@id')));
        $twice = array_keys(array_filter(array_count_values($ids), fn (int $n) => $n > 1));
        $twice === [] || $faults[] = 'the same id twice: '.implode(', ', array_slice($twice, 0, 4));
        $main = $x->query('//main')->item(0) ?? $x->query('//body')->item(0);
        $said = [];

        foreach ($x->query('.//text()|.//@placeholder|.//@aria-label|.//@title', $main) as $t) {
            trim((string) $t->nodeValue) === '' || $said[] = trim((string) $t->nodeValue);
        }

        $text = str_replace($names, '', implode("\n", $said));
        preg_match_all('/(?<![\w.\/@])[a-z][a-z_]+(?:\.[a-z][a-z_0-9]*)+(?![\w(\/.@])/', $text, $keys);
        $missing = array_filter(array_unique($keys[0]), fn (string $k) => ! preg_match('/\.(com|bd|jpg|png|xlsx|pdf|app|gov|org)$/', $k));
        $missing === [] || $faults[] = 'words missing: '.implode(', ', $missing);
        preg_match('/.{0,40}\S *—.{0,40}|.{0,40}— *\S.{0,40}|.{0,40}[^\d০-৯\s]\s*–.{0,40}/u', $text, $m) && $faults[] = 'a long dash: '.$m[0];
        preg_match('/.{0,30}(?<![\w]):[a-z_]{2,}.{0,20}/u', $text, $m) && $faults[] = 'a place not filled: '.$m[0];

        if ($locale === 'en') {
            preg_match_all('/[^\n]*(?<!\d)[\x{0985}-\x{09B9}][^\n]*/u', $text, $m);
            $m[0] === [] || $faults[] = 'Bangla on an English page: '.implode(' | ', array_slice(array_unique($m[0]), 0, 4));
        } else {
            preg_match_all('/(?<![\w@.\/])[A-Za-z]{3,}(?![\w@.\/])/', $text, $m);
            $left = array_diff(array_unique($m[0]), ['SMS', 'Excel', 'PDF', 'HisabDali', 'WhatsApp', 'CSV', 'xlsx', 'SSC', 'HSC', 'QR', 'GPS', 'English', 'Tab', 'Nagad', 'SRV', 'JPG', 'PNG', 'WebP', 'bdlaws']);
            $left === [] || $faults[] = 'English on a Bangla page: '.implode(', ', array_slice($left, 0, 8));
        }

        return [array_values(array_unique($links)), $faults];
    }

    /**
     * Every form of these pages is sent with odd values: nothing, words where
     * a number belongs, a list where one value belongs, a sum that is far too
     * large. None may end in a fault of the server, nor the page that follows.
     *
     * @param  list<string>  $pages  addresses
     * @return list<string> faults
     */
    protected function sendOddForms(array $pages): array
    {
        $faults = [];
        $odd = ['nothing' => fn () => '', 'words' => fn () => 'কখগ<b>"', 'list' => fn () => ['x' => ['y' => '1']], 'large' => fn () => '৯৯৯৯৯৯৯৯৯৯৯৯৯৯৯৯৯৯৯', 'minus' => fn () => '-১'];

        foreach ($pages as $url) {
            $html = $this->get($url);

            if ($html->status() !== 200) {
                $faults[] = $html->status().' '.$url;

                continue;
            }

            $dom = new DOMDocument;
            @$dom->loadHTML('<?xml encoding="utf-8">'.$html->getContent());
            $x = new DOMXPath($dom);

            foreach ($x->query('//main//form') as $form) {
                $action = $form->getAttribute('action') ?: $url;
                $get = strtoupper($form->getAttribute('method') ?: 'GET') === 'GET';

                foreach ($odd as $how => $value) {
                    $send = [];

                    foreach ($x->query('.//input|.//select|.//textarea', $form) as $field) {
                        $name = $field->getAttribute('name');

                        if ($name === '' || $name === '_token') {
                            continue;
                        }

                        $keep = $field->getAttribute('type') === 'hidden' && $how !== 'list' || $name === '_method';
                        \Illuminate\Support\Arr::set($send, trim(str_replace(['][', '[', ']'], ['.', '.', ''], $name), '.'), $keep ? $field->getAttribute('value') : $value());
                    }

                    $r = $get ? $this->get($action.(str_contains($action, '?') ? '&' : '?').http_build_query($send)) : $this->from($url)->post($action, $send);

                    if ($r->status() >= 500) {
                        $faults[] = $how.' '.parse_url($action, PHP_URL_PATH).': '.$r->status().' '.\Illuminate\Support\Str::limit((string) $r->exception?->getMessage(), 200).' '.basename((string) $r->exception?->getFile()).':'.$r->exception?->getLine();
                    } elseif ($r->isRedirect()) {
                        $next = $this->get((string) $r->headers->get('Location'));
                        $next->status() >= 500 && $faults[] = $how.' then '.parse_url((string) $r->headers->get('Location'), PHP_URL_PATH).': '.\Illuminate\Support\Str::limit((string) $next->exception?->getMessage(), 200).' '.basename((string) $next->exception?->getFile()).':'.$next->exception?->getLine();
                    }
                }
            }
        }

        return array_values(array_unique($faults));
    }
}
