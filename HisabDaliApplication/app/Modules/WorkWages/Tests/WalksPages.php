<?php

namespace App\Modules\WorkWages\Tests;

use App\Models\BusinessModule;
use App\Modules\Ledger\Support\BusinessBooks;
use App\Support\Access\CurrentBusiness;
use App\Support\Business\BusinessSetup;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;

/**
 * M70, M71, M72 A person who only has the pages: opens a page, presses a link
 * or a button that is really there, fills the boxes of the form as it stands
 * (what is filled in already goes along) and lands where the app sends them.
 * Every link of a page that was opened has to open too. No helper of a module
 * is used. Added by hand (batch 42).
 */
trait WalksPages
{
    private ?HTMLDocument $doc = null;

    private string $at = '';

    /** @var array<string, true> links that were tried */
    private array $tried = [];

    /** @var list<string> */
    private array $broken = [];

    /** Opens a page and tries its links once. */
    protected function go(string $url, bool $links = true): TestResponse
    {
        $hops = 0;

        do {
            $page = $this->get($url);
            $again = $page->isRedirect();
            $url = $again ? (string) $page->headers->get('Location') : $url;
        } while ($again && ++$hops < 6);

        $this->assertSame(200, $page->getStatusCode(), $url.' '.mb_substr((string) $page->exception?->getMessage(), 0, 300));
        $this->at = $url;
        $this->read($page);
        $links && $this->tryLinks();

        return $page;
    }

    /** Presses the link of the page whose words or address hold $what. */
    protected function follow(string $what, bool $links = true): TestResponse
    {
        // What the page itself offers goes before the menu.
        foreach ([...$this->doc->querySelectorAll('main a[href]'), ...$this->doc->querySelectorAll('a[href]')] as $a) {
            if (str_contains($this->words($a), $what) || str_contains((string) $a->getAttribute('href'), $what)) {
                return $this->go(html_entity_decode((string) $a->getAttribute('href')), $links);
            }
        }

        $this->fail('No link "'.$what.'" on '.$this->at);
    }

    /**
     * Fills the form whose address ends with $action and sends it.
     *
     * @param  array<string, string|int|bool|null>  $typed  name of the box => what is typed; "@words" picks an option of a list by its words, true ticks a box
     * @param  ?string  $error  the box (or nothing: '*') that is to be refused; null: nothing is refused
     */
    protected function send(string $action, array $typed = [], ?string $error = null, ?string $button = null): TestResponse
    {
        $form = $this->form($action);
        [$fields, $lists] = $this->boxes($form);

        foreach ($typed as $name => $value) {
            $known = array_key_exists($name, $fields) || isset($lists[$name]);
            $this->assertTrue($known, 'No box "'.$name.'" in the form '.$action.' on '.$this->at.'; there are: '.implode(', ', array_keys($fields + $lists)));

            if (is_string($value) && str_starts_with($value, '@')) {
                $hit = array_filter($lists[$name] ?? [], fn (string $w) => str_contains($w, substr($value, 1)));
                $this->assertNotSame([], $hit, $value.' is not in the list '.$name.': '.implode(' | ', $lists[$name] ?? []));
                $value = (string) array_key_first($hit);
            } elseif (isset($lists[$name]) && $value !== null && $value !== true) {
                $this->assertArrayHasKey((string) $value, $lists[$name], 'Not in the list '.$name);
            }

            $fields[$name] = $value === true ? (string) (array_key_first($lists[$name] ?? []) ?? '1') : $value;
        }

        $url = html_entity_decode((string) ($form->getAttribute('action') ?: $this->at));
        $method = strtoupper((string) ($form->getAttribute('method') ?: 'GET'));

        foreach ($button === null ? [] : [explode('=', $button, 2)] as [$n, $v]) {
            $fields[$n] = $v;
        }

        parse_str(http_build_query(array_filter($fields, fn ($v) => $v !== null)), $data);

        if ($method === 'GET') {
            return $this->go($url.(str_contains($url, '?') ? '&' : '?').http_build_query($data));
        }

        $page = $this->from($this->at)->post($url, $data);
        $bag = $page->isRedirect() ? session('errors') : null;
        $errors = $bag instanceof ViewErrorBag ? $bag->getBag('default')->getMessages() : (array) data_get($bag, 'default.messages', []);

        if ($error === null) {
            $this->assertSame([], $errors, 'Refused: '.$action.' on '.$this->at);
            $this->assertNull(session('error'), $action.': '.json_encode(session('error'), JSON_UNESCAPED_UNICODE));
        } else {
            $this->assertTrue($errors !== [] || session('error') !== null, 'Not refused: '.$action);
            $error === '*' || $this->assertArrayHasKey($error, $errors, json_encode($errors, JSON_UNESCAPED_UNICODE));
        }

        $this->assertTrue($page->isRedirect() || $page->isOk(), $action.' gives '.$page->getStatusCode().' '.mb_substr((string) $page->exception?->getMessage(), 0, 300));

        if ($page->isRedirect()) {
            return $this->go((string) $page->headers->get('Location'));
        }

        $this->read($page);

        return $page;
    }

    /** What the open page says, without the menu. */
    protected function says(): string
    {
        return $this->words($this->doc->querySelector('main') ?? $this->doc->body);
    }

    protected function sees(string ...$words): void
    {
        foreach ($words as $w) {
            $this->assertStringContainsString($w, $this->says(), $this->at);
        }
    }

    protected function seesNot(string ...$words): void
    {
        foreach ($words as $w) {
            $this->assertStringNotContainsString($w, $this->says(), $this->at);
        }
    }

    protected function hasForm(string $action): bool
    {
        return $this->find($action) !== null;
    }

    /** Nothing that was offered on any page ended in an error. */
    protected function nothingBroken(): void
    {
        $this->assertSame([], $this->broken);
    }

    /**
     * The same person opens a second business of the same kind: every address that was seen in the first one opens without an error or is not there,
     * and says nothing of the first.
     *
     * @param  list<string>  $modules
     * @param  list<string>  $names  words that belong to the first business only
     */
    protected function nothingInTheOtherBusiness(string $type, array $modules, array $names): void
    {
        $user = auth()->user();
        $other = BusinessSetup::create($user, ['name' => 'আরেকটা', 'type' => $type, 'district' => 'dhaka', 'upazila' => 'সাভার']);
        BusinessBooks::setUp($other);

        foreach ($modules as $module) {
            BusinessModule::query()->withoutGlobalScopes()->updateOrCreate(['business_id' => $other->getKey(), 'module' => $module], ['enabled' => true]);
        }

        $this->actingAs($user)->withSession([CurrentBusiness::SESSION_KEY => $other->getKey()]);
        $this->freshAccess();
        $this->openBusinessAs($user, $other);
        [$bad, $gone] = [[], 0];

        foreach (array_keys($this->tried) as $url) {
            $page = $this->get($url);
            $gone += $page->getStatusCode() === 404 ? 1 : 0;
            $leaks = array_filter($names, fn (string $n) => str_contains((string) $page->getContent(), $n));
            ($page->getStatusCode() < 500 && $leaks === []) || $bad[] = $page->getStatusCode().' '.$url.' '.implode(', ', $leaks);
        }

        $this->assertSame([], $bad);
        $this->assertGreaterThan(3, $gone);
    }

    /** ১২৩ */
    protected function bn(string|int|float $n): string
    {
        return strtr((string) $n, array_combine(range('0', '9'), ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']));
    }

    private function read(TestResponse $page): void
    {
        $html = (string) $page->getContent();
        $this->doc = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        $files = 'work_wages|work_wage_rates|factory_[a-z]+|furniture_[a-z]+|brick_[a-z]+|sale_plans|sales|purchases|loans|vouchers|items|stock|reports|panel|ui';
        $this->assertSame(0, preg_match('/(?<![\w.\/"=])('.$files.')\.[a-z_]+(\.[a-z_0-9]+)+(?![\w(\/])/', $this->words($this->doc->body), $m), $this->at.' lacks the words '.($m[0] ?? ''));
    }

    private function tryLinks(): void
    {
        $was = [$this->doc, $this->at];

        foreach ($this->doc->querySelectorAll('a[href]') as $a) {
            $url = explode('#', html_entity_decode((string) $a->getAttribute('href')))[0];
            $path = (string) parse_url($url, PHP_URL_PATH);

            if ($url === '' || ! str_contains($path, '/panel') || isset($this->tried[$url]) || preg_match('/logout|locale|\/export|switch/', $url) === 1) {
                continue;
            }

            $this->tried[$url] = true;
            $page = $this->get($url);
            $to = $url;

            for ($i = 0; $i < 5 && $page->isRedirect(); $i++) {
                $to = (string) $page->headers->get('Location');
                $page = $this->get($to);
            }

            $page->getStatusCode() === 200 || $this->broken[] = $page->getStatusCode().' '.$url.' ('.$this->words($a).') on '.$was[1].' '.mb_substr((string) $page->exception?->getMessage(), 0, 200);
        }

        [$this->doc, $this->at] = $was;
    }

    private function find(string $action): ?Element
    {
        $hits = array_filter(iterator_to_array($this->doc->querySelectorAll('form')), fn (Element $f) => str_ends_with(explode('?', html_entity_decode((string) $f->getAttribute('action')))[0], $action));
        // One that writes before one that only looks.
        usort($hits, fn (Element $a, Element $b) => strcasecmp((string) $b->getAttribute('method'), (string) $a->getAttribute('method')));

        return $hits[0] ?? null;
    }

    private function form(string $action): Element
    {
        return $this->find($action) ?? $this->fail('No form "'.$action.'" on '.$this->at.'; there are: '.implode(', ', array_map(fn ($f) => (string) $f->getAttribute('action'), iterator_to_array($this->doc->querySelectorAll('form')))));
    }

    /** @return array{0: array<string, ?string>, 1: array<string, array<string, string>>} what is filled in, and the choices of lists, radios and ticks */
    private function boxes(Element $form): array
    {
        [$fields, $lists] = [[], []];

        foreach ($form->querySelectorAll('input[name], textarea[name], select[name]') as $box) {
            $name = html_entity_decode((string) $box->getAttribute('name'));

            if ($box->hasAttribute('disabled')) {
                continue;
            }

            if ($box->tagName === 'SELECT') {
                $first = null;

                foreach ($box->querySelectorAll('option') as $o) {
                    $lists[$name][(string) ($o->getAttribute('value') ?? $this->words($o))] = $this->words($o);
                    $first ??= (string) $o->getAttribute('value');
                    $o->hasAttribute('selected') && $fields[$name] = (string) $o->getAttribute('value');
                }

                $fields[$name] ??= $first;

                continue;
            }

            $type = strtolower((string) $box->getAttribute('type'));

            if ($type === 'radio' || $type === 'checkbox') {
                $lists[$name][(string) ($box->getAttribute('value') ?? 'on')] = $this->words($box->closest('label') ?? $box);
                $box->hasAttribute('checked') && $fields[$name] = (string) ($box->getAttribute('value') ?? 'on');

                continue;
            }

            if ($type === 'hidden' && str_ends_with($name, '[]')) {
                $fields[substr($name, 0, -1).count($fields).']'] = (string) $box->getAttribute('value');

                continue;
            }

            if ($type !== 'submit' && $type !== 'file') {
                $fields[$name] = $box->tagName === 'TEXTAREA' ? (string) $box->textContent : (string) $box->getAttribute('value');
            }
        }

        return [$fields, $lists];
    }

    private function words(?Element $e): string
    {
        if ($e === null) {
            return '';
        }

        $html = (string) preg_replace('/<(script|style|template)\b.*?<\/\1>/su', ' ', $e->innerHTML);

        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)))));
    }
}
