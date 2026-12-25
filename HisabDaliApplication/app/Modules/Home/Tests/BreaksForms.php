<?php

namespace App\Modules\Home\Tests;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;

/**
 * Sends every form of a page back with one value at a time that no browser
 * sends (a list, a sum of thirty digits, a day that does not exist, words
 * where a choice belongs) and looks at the page that follows: neither may be
 * an error page. Added by hand (batch 34).
 */
trait BreaksForms
{
    private const ODD = ['list' => [['x' => ['y']]], 'huge' => '999999999999999999999999999999', 'day' => '2026-13-45', 'words' => "' <b>কিছু</b> 𝄞"];

    /** @param list<string> $urls @return list<string> what broke */
    protected function breakForms(array $urls, string $only): array
    {
        $broken = $done = [];

        foreach (array_unique($urls) as $url) {
            $html = (string) $this->get($url)->getContent();

            foreach ($this->formsOf($html) as [$action, $fields]) {
                $path = (string) parse_url($action, PHP_URL_PATH);
                $kind = preg_replace('/[0-9a-f]{8}-[0-9a-f-]{27}/', '#', $path).'|'.implode(',', array_keys($fields));

                if (! str_starts_with($path, $only) || isset($done[$kind])) {
                    continue;
                }

                $done[$kind] = true;
                $this->tryOnce($url, $action, $fields, $kind.' as it is', $broken);

                foreach (array_keys($fields) as $name) {
                    foreach (in_array($name, ['_token', '_method'], true) ? [] : self::ODD as $odd => $value) {
                        $this->tryOnce($url, $action, [$name => $value] + $fields, strtok($kind, '|').' '.$name.'='.$odd, $broken);
                    }
                }
            }
        }

        $this->assertNotSame([], $done);

        return $broken;
    }

    /** Every form of these pages that is sent to an address under $only. @param list<string> $urls @return list<array{0: string, 1: array<string, mixed>}> */
    protected function forms(array $urls, string $only): array
    {
        $all = array_merge(...array_map(fn (string $url) => $this->formsOf((string) $this->get($url)->getContent()), array_values(array_unique($urls))));

        return array_values(array_filter($all, fn (array $form) => str_starts_with((string) parse_url($form[0], PHP_URL_PATH), $only)));
    }

    /**
     * What somebody else may do with the forms of another book: send them as
     * they are, or put one id of it into an own form.
     *
     * @param  list<array{0: string, 1: array<string, mixed>}>  $theirs
     * @param  list<array{0: string, 1: array<string, mixed>}>  $own
     * @return list<string> what was taken
     */
    protected function borrowed(array $theirs, array $own): array
    {
        $id = '/[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f-]{22}/';
        $path = fn (string $action) => (string) preg_replace($id, '#', (string) parse_url($action, PHP_URL_PATH));
        $taken = $foreign = [];

        foreach ($theirs as [$action, $fields]) {
            $ids = array_filter($fields, fn (mixed $v, string $k) => is_string($v) && $k !== 'form_key' && preg_match($id, $v) === 1, ARRAY_FILTER_USE_BOTH);
            foreach ($ids as $name => $value) {
                $foreign[preg_replace($id, '#', $name)][$value] = true;
            }
            if (preg_match($id, $action) === 1 || $ids !== []) {
                $this->sent($action, $fields) && $taken[] = $path($action).' of another book';
            }
        }
        foreach ($own as [$action, $fields]) {
            foreach ($fields as $name => $value) {
                foreach (is_string($value) && $name !== 'form_key' && preg_match($id, $value) === 1 ? array_keys($foreign[preg_replace($id, '#', $name)] ?? []) : [] as $other) {
                    $this->sent($action, [$name => $other] + $fields) && $taken[] = $path($action).' with '.preg_replace($id, '#', $name).' of another book';
                }
            }
        }

        return array_values(array_unique($taken));
    }

    /** Was it done? Nothing of it stays. @param array<string, mixed> $fields */
    private function sent(string $action, array $fields): bool
    {
        $level = DB::transactionLevel();
        DB::beginTransaction();
        session()->forget(['success', 'errors', 'error']);
        $data = [];

        foreach ($fields as $name => $value) {
            data_set($data, str_replace(['][', '[', ']'], ['.', '.', ''], rtrim($name, '[]')), $value);
        }

        $response = $this->post($action, $data);
        $done = $response->getStatusCode() < 400 && session()->has('success');

        while (DB::transactionLevel() > $level) {
            DB::rollBack();
        }

        return $done;
    }

    /** Pages that show the key of a word that is missing in English. @param list<string> $urls @return list<string> */
    protected function wordless(array $urls, string $files): array
    {
        $out = [];
        $this->app->setLocale('en');
        $this->withSession(['locale' => 'en']);

        foreach (array_unique($urls) as $url) {
            $html = (string) preg_replace(['/<(script|style)\b.*?<\/\1>/s', '/\s(href|action|src|formaction|name|id|for|class|data-[a-z-]+|x-[a-z:.-]+)="[^"]*"/'], '', (string) $this->get($url)->getContent());
            preg_match_all('/\b(?:'.$files.')\.[a-z_]+(?:\.[a-z_]+)*/', $html, $found) > 0 && $out[] = preg_replace('/[0-9a-f]{8}-[0-9a-f-]{27}/', '#', $url).': '.implode(', ', array_unique($found[0]));
        }

        $this->app->setLocale('bn');
        $this->withSession(['locale' => 'bn']);

        return $out;
    }

    /** @param array<string, mixed> $fields @param list<string> $broken */
    private function tryOnce(string $url, string $action, array $fields, string $what, array &$broken): void
    {
        $level = DB::transactionLevel();
        DB::beginTransaction();
        $data = [];

        // "parts[1][paisa]" as a browser would send it.
        foreach ($fields as $name => $value) {
            data_set($data, str_replace(['][', '[', ']'], ['.', '.', ''], rtrim($name, '[]')), $value);
        }

        $response = $this->from($url)->post($action, $data);
        $next = $response->isRedirect() ? $this->get((string) $response->headers->get('Location')) : null;

        foreach (['' => $response, ', the page after it' => $next] as $where => $r) {
            if ($r !== null && $r->getStatusCode() >= 500) {
                $broken[] = $what.$where.': '.mb_substr((string) $r->exception?->getMessage(), 0, 160);
            }
        }

        while (DB::transactionLevel() > $level) {
            DB::rollBack();
        }
    }

    /** @return list<array{0: string, 1: array<string, mixed>}> address, name => a value that could be right */
    private function formsOf(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        $path = new DOMXPath($dom);
        $out = [];

        foreach ($path->query('//form') ?: [] as $form) {
            /** @var DOMElement $form */
            if (strtolower($form->getAttribute('method')) !== 'post') {
                continue;
            }

            $fields = [];

            foreach ($path->query('.//input|.//select|.//textarea', $form) ?: [] as $box) {
                /** @var DOMElement $box */
                $name = $box->getAttribute('name');
                $type = strtolower($box->getAttribute('type'));

                if ($name === '' || in_array($type, ['file', 'submit', 'button'], true) || (in_array($type, ['radio', 'checkbox'], true) && isset($fields[$name]) && ! $box->hasAttribute('checked'))) {
                    continue;
                }

                if ($box->nodeName === 'select') {
                    $picked = $path->query('.//option[@selected]', $box)->item(0) ?? $path->query('.//option[string-length(@value) > 0]', $box)->item(0);
                    $fields[$name] = $picked instanceof DOMElement ? $picked->getAttribute('value') : '';
                } else {
                    $value = $box->nodeName === 'textarea' ? $box->textContent : $box->getAttribute('value');
                    $fields[$name] = $value !== '' ? $value : match (true) {
                        $type === 'date' => '2026-12-20',
                        in_array($box->getAttribute('inputmode'), ['numeric', 'decimal', 'tel'], true) => '10',
                        default => 'কিছু কথা',
                    };
                }
            }

            $out[] = [$form->getAttribute('action'), $fields];
        }

        return $out;
    }
}
