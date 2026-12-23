<?php

namespace App\Modules\Payroll\Support;

use App\Models\Business;
use App\Models\Membership;
use App\Modules\Hr\Models\Employee;
use App\Modules\Notifications\Support\Notify;
use App\Modules\Payroll\Models\PayLine;
use App\Modules\Payroll\Models\PayRun;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\Sms\Models\SmsMessage;
use App\Modules\Sms\Support\BusinessSms;
use App\Support\Audit\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * M79.07 The payslip: an approved line of a run, in words and digits of
 * Bangla or English, on paper, as a notice to the employee and, when
 * somebody presses it, as a short SMS paid from the SMS of the business.
 * Added by hand (batch 19).
 */
final class Payslips
{
    public const PAPERS = ['a4', 'half'];

    /**
     * What the pages and the paper show, in one language.
     *
     * @return array{lang: string, name: string, number: string, post: ?string, title: string, month: string, earn: list<array{name: string, note: string, amount: string}>, cuts: list<array{name: string, note: string, amount: string}>, gross: string, off: string, net: string, days: list<array{name: string, value: string}>}
     */
    public static function data(PayLine $line, string $lang): array
    {
        $line->loadMissing('run.bonus');
        $layout = ['language' => $lang];
        $money = fn (int $paisa) => PrintLayout::money($layout, $paisa);
        $row = fn (array $i) => ['name' => self::itemName($i, $lang), 'note' => self::note($i, $lang), 'amount' => $money((int) $i['amount'])];

        return [
            'lang' => $lang, 'name' => (string) $line->getAttribute('name'), 'number' => PrintLayout::num($layout, (string) $line->number), 'post' => $line->post,
            'title' => $line->run->title($lang), 'month' => PayRun::monthIn((string) $line->run->month, $lang),
            'earn' => array_map($row, $line->side('earn')), 'cuts' => array_map($row, [...$line->side('cut'), ...$line->side('kept'), ...$line->side('advance')]),
            'gross' => $money($line->gross_paisa), 'off' => $money($line->cut_paisa + $line->kept_paisa + $line->advance_paisa), 'net' => $money($line->net_paisa),
            'days' => $line->run->kind === 'salary' ? self::daysOf((array) $line->facts, $lang) : [],
            // M79.10 (batch 26): what the business put into the provident fund on top.
            'fund' => ($more = (int) ($line->facts['funds']['pf_business'] ?? 0)) > 0 ? (string) __('payroll.slip.fund', ['amount' => $money($more)], $lang) : null,
        ];
    }

    /** @param array<string, mixed> $item */
    public static function itemName(array $item, ?string $lang = null): string
    {
        $lang ??= app()->getLocale();
        $own = trim((string) ($item['name'] ?? ''));
        $say = fn (string $key) => (string) __('payroll.items.'.$key, [], $lang);

        return match ($item['key']) {
            'allowance' => $own !== '' ? $own : $say('allowance_'.$item['ref']),
            'bonus' => $own,
            'piece' => $own,
            'plus', 'minus', 'fine' => $say($item['key']).': '.$own,
            'advance' => $say('advance').' '.PrintLayout::num(['language' => $lang], $own),
            default => $say($item['key']),
        };
    }

    /** "2.5 days", "3 h 20 min", "120", "of sales of ৳…". @param array<string, mixed> $item */
    public static function note(array $item, ?string $lang = null): string
    {
        $lang ??= app()->getLocale();
        $count = (int) ($item['count'] ?? 0);

        return $count === 0 ? '' : match ($item['unit'] ?? '') {
            'days' => self::daysText(2 * $count, $lang),
            'halves' => self::daysText($count, $lang),
            'minutes' => self::hoursText($count, $lang),
            'pieces' => self::num(rtrim(rtrim(intdiv($count, 1000).'.'.str_pad((string) ($count % 1000), 3, '0', STR_PAD_LEFT), '0'), '.'), $lang),
            'sales' => (string) __('payroll.of_sales', ['amount' => PrintLayout::money(['language' => $lang], $count)], $lang),
            default => '',
        };
    }

    public static function daysText(int $halves, ?string $lang = null): string
    {
        $lang ??= app()->getLocale();

        return (string) __('payroll.days_count', ['count' => self::num(intdiv($halves, 2).($halves % 2 ? '.5' : ''), $lang)], $lang);
    }

    public static function hoursText(int $minutes, ?string $lang = null): string
    {
        $lang ??= app()->getLocale();

        return (string) __('payroll.hours_count', ['h' => self::num((string) intdiv($minutes, 60), $lang), 'm' => self::num((string) ($minutes % 60), $lang)], $lang);
    }

    /** The slips of a run or one of them on paper. @param Collection<int, PayLine> $lines @return array<string, mixed> */
    public static function paper(Business $business, Collection $lines, string $lang, string $paper): array
    {
        // The business's head for every paper (M12.08); its lines for signing are for buyers and sellers, a payslip has its own.
        return ['layout' => ['language' => $lang] + PrintLayout::for($business, 'payslip'), 'slips' => $lines->map(fn (PayLine $l) => self::data($l, $lang))->values()->all(), 'paper' => $paper, 'lang' => $lang];
    }

    /** Somebody of the office looked at a sheet with everybody's pay: written down once in a while, not at every click (one employee: StaffMoney's SalaryLook). */
    public static function looked(Business $business, \Illuminate\Database\Eloquent\Model $what, string $summary): void
    {
        if (Cache::add('payroll.looked.'.auth()->id().'.'.$what->getKey(), 1, now()->addMinutes((int) PayrollSettings::get('viewed_minutes')))) {
            Audit::record('hr.salary.list_viewed', $what, summary: $summary, business: $business);
        }
    }

    /** A notice in the app to everybody of an approved run who has a login; no amount in it, a phone shows it on its lock screen. */
    public static function tell(Business $business, PayRun $run): void
    {
        try {
            $title = $body = [];

            foreach (['bn', 'en'] as $lang) {
                $title[$lang] = (string) __('payroll.notice.title', [], $lang);
                $body[$lang] = strtr((string) __('payroll.notice.body', ['title' => $run->title($lang)], $lang), '{}', '()');
            }

            foreach ($run->lines()->where('gross_paisa', '>', 0)->with('employee.membership')->get() as $line) {
                $userId = self::loginOf($line->employee);
                $userId === null || Notify::send($business, [$userId], 'payroll.slip', ['title' => $title, 'body' => $body, '_dedupe' => (string) $line->getKey()], route('panel.my_payslips.show', $line, absolute: false));
            }
        } catch (Throwable $e) {
            Log::warning('payroll.notice failed', ['run' => (string) $run->getKey(), 'error' => $e->getMessage()]);
        }
    }

    /**
     * Who would get an SMS now, with the text of each and what it costs.
     *
     * @return array{ready: list<array{line: PayLine, body: string}>, sent: int, without: list<string>, more: int, preview: array{count: int, segments: int, balance: int, enough: bool}}
     */
    public static function smsPlan(Business $business, PayRun $run): array
    {
        $ready = [];
        $without = [];
        $sent = 0;

        foreach ($run->lines()->where('net_paisa', '>', 0)->with(['party', 'run.bonus'])->get() as $line) {
            if ($line->sms_at !== null) {
                $sent++;
            } elseif (BusinessSms::normalizeMobile($line->party?->mobile) === null || $line->party->getAttribute('sms_opt_out')) {
                $without[] = (string) $line->getAttribute('name');
            } else {
                $ready[] = ['line' => $line, 'body' => self::smsText($business, $line)];
            }
        }

        $most = (int) PayrollSettings::get('sms_batch');
        $now = array_slice($ready, 0, $most);

        return ['ready' => $now, 'sent' => $sent, 'without' => $without, 'more' => count($ready) - count($now), 'preview' => BusinessSms::preview($business, array_map(fn ($r) => [(string) $r['line']->party->mobile, $r['body']], $now))];
    }

    /**
     * Send them. A line is taken (sms_at) before its message goes, so two
     * presses never send twice; one that did not go is free again.
     *
     * @return array{sent: int, not_sent: int}
     *
     * @throws PayrollException state, sms_none, sms_balance
     */
    public static function sendSms(Business $business, PayRun $run, string $userId): array
    {
        if (! $run->isApproved()) {
            throw new PayrollException('state', ['state' => __('payroll.states.'.$run->state)]);
        }

        $plan = self::smsPlan($business, $run);

        if ($plan['ready'] === []) {
            throw new PayrollException('sms_none', [], 'sms');
        }

        if (! $plan['preview']['enough']) {
            throw new PayrollException('sms_balance', [], 'sms');
        }

        $out = ['sent' => 0, 'not_sent' => 0];

        foreach ($plan['ready'] as ['line' => $line, 'body' => $body]) {
            $free = PayLine::query()->withoutGlobalScope('business')->whereKey($line->getKey())->whereNull('sms_at')->whereHas('run', fn ($q) => $q->where('state', PayRun::APPROVED));

            if ($free->update(['sms_at' => now()]) === 0) {
                continue;
            }

            $message = BusinessSms::send($business, (string) $line->party->mobile, $body, 'payslip', $line->party, $line, $userId);

            if (in_array($message->status, [SmsMessage::FAILED, SmsMessage::NO_BALANCE], true)) {
                PayLine::query()->withoutGlobalScope('business')->whereKey($line->getKey())->update(['sms_at' => null]);
                $out['not_sent']++;
            } else {
                $out['sent']++;
            }
        }

        Audit::record('hr.payslip.sms', $run, summary: __('payroll.audit.sms', ['title' => $run->title('bn')], 'bn'), meta: $out, business: $business);

        return $out;
    }

    /** Short, in the language of the business's papers: who from, what for, how much in all. */
    public static function smsText(Business $business, PayLine $line): string
    {
        $lang = $business->setting('document_language') === 'en' ? 'en' : 'bn';

        return (string) __('payroll.sms_text', ['business' => mb_substr((string) $business->name, 0, 40), 'title' => $line->run->title($lang), 'net' => PrintLayout::money(['language' => $lang], $line->net_paisa)], $lang);
    }

    private static function loginOf(?Employee $employee): ?string
    {
        $membership = $employee?->membership;

        return $membership !== null && $membership->status === Membership::ACTIVE && $membership->user_id !== null ? (string) $membership->user_id : null;
    }

    /** @param array<string, mixed> $facts @return list<array{name: string, value: string}> */
    private static function daysOf(array $facts, string $lang): array
    {
        $out = [];

        foreach (['days' => 2, 'came_halves' => 1, 'paid_leave_halves' => 1, 'absent' => 2, 'half' => 2, 'late' => 2, 'not_marked' => 2, 'labour_halves' => 1] as $key => $times) {
            if (($n = (int) ($facts[$key] ?? 0)) > 0) {
                $out[] = ['name' => (string) __('payroll.facts.'.$key, [], $lang), 'value' => self::daysText($n * $times, $lang)];
            }
        }

        ($facts['minutes_over'] ?? 0) > 0 && $out[] = ['name' => (string) __('payroll.facts.minutes_over', [], $lang), 'value' => self::hoursText((int) $facts['minutes_over'], $lang)];

        return $out;
    }

    private static function num(string $value, string $lang): string
    {
        return PrintLayout::num(['language' => $lang], $value);
    }
}
