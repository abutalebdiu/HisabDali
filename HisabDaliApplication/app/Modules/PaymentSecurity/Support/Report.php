<?php

namespace App\Modules\PaymentSecurity\Support;

use App\Modules\PaymentSecurity\Models\PaymentSecurityRun;
use App\Support\Display;

/** M26.09 What a run found, in words: for the page and for the command. Added by hand (batch 16). */
final class Report
{
    /** @param array<string, mixed> $finding @param string $part title, bad or fix */
    public static function words(array $finding, string $part): string
    {
        $v = (array) ($finding['values'] ?? []);
        $list = array_map(fn ($x) => in_array($x, ['paid', 'failed', 'cancelled', 'refund'], true) ? (string) __('payment_security.tries.'.$x) : (string) $x, (array) ($v['list'] ?? []));
        $text = trim((string) __('payment_security.checks.'.$finding['key'].'.'.$part, [
            'list' => $list === [] ? '-' : implode(', ', $list), 'count' => Display::number((int) ($v['count'] ?? 0)), 'need' => Display::number((int) ($v['need'] ?? 0)), 'hours' => Display::number((int) ($v['hours'] ?? 0)),
        ]));

        return $part === 'title' && ($finding['gateway'] ?? null) !== null ? $text.': '.__('site.checkout.payments.'.$finding['gateway'].'.title') : $text;
    }

    public static function result(PaymentSecurityRun $run): string
    {
        return (string) __('payment_security.result.'.($run->passed ? 'passed' : 'failed'), ['count' => Display::number($run->failed), 'all' => Display::number($run->musts)]);
    }

    /** @return list<string> */
    public static function lines(PaymentSecurityRun $run): array
    {
        $out = [];

        foreach ($run->sorted() as $f) {
            $out[] = '['.($f['ok'] ? 'OK' : ($f['must'] ? 'MUST' : 'SHOULD')).'] '.self::words($f, 'title');

            if (! $f['ok']) {
                $out[] = '    '.self::words($f, 'bad');
                $out[] = '    '.__('payment_security.how').' '.self::words($f, 'fix');
            }
        }

        $out[] = __('payment_security.title').': '.self::result($run);

        return $out;
    }
}
