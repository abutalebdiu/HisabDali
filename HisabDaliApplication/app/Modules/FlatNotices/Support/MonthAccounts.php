<?php

namespace App\Modules\FlatNotices\Support;

use App\Models\Business;
use App\Modules\Breaches\Support\MobileText;
use App\Modules\FlatCharges\Support\Charges;
use App\Modules\FlatNotices\Models\FlatMonthAccount;
use App\Modules\Flats\Support\FlatException;
use App\Modules\Flats\Support\FlatSettings;
use App\Modules\Funds\Models\Fund;
use App\Modules\Funds\Support\Funds;
use App\Modules\MosquePublic\Support\Figures;
use App\Modules\MosquePublic\Support\Months;
use App\Support\Access\Access;
use App\Support\Audit\Audit;
use App\Support\Display;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M50.05 The account of a month for every member: what was there, came in and
 * went out by heading, what is left, the reserve fund, and how many flats owe
 * how much in all. Somebody looks at it and publishes it; from then on these
 * figures are frozen, and when the books move a new version is made. No public
 * page: it goes to the board, by hand into WhatsApp, or by SMS. The sums by
 * heading are those of the mosque (MosquePublic\Support\Figures). Which flats
 * owe stands in it only on wish, by flat and never with a name. The only
 * writer of flat_month_accounts. Added by hand (batch 31).
 */
final class MonthAccounts
{
    /** Months that are over and stand in the books, the newest first. @return list<string> */
    public static function offered(Business $business): array
    {
        return array_values(array_filter(Months::offered($business), Months::isOver(...)));
    }

    /**
     * From the books now.
     *
     * @return array{figures: array<string, mixed>, owing: array{on: string, flats: int, paisa: int, reserve: ?int, list: list<array{0: string, 1: int}>}}
     */
    public static function read(Business $business, string $ym): array
    {
        $dues = Charges::dues($business, Months::last($ym));
        $reserve = Fund::query()->withoutGlobalScope('business')->where('business_id', $business->getKey())->where('kind', Fund::RESERVE)->pluck('id');
        $moneys = Funds::moneys((string) $business->getKey(), Months::last($ym));

        return ['figures' => Figures::read($business, $ym), 'owing' => [
            // What was asked for up to the last day of the month and has not come until today.
            'on' => FlatSettings::today(), 'flats' => $dues->count(), 'paisa' => (int) $dues->sum('owed'), 'reserve' => $reserve->isEmpty() ? null : (int) $reserve->sum(fn ($id) => $moneys[(string) $id] ?? 0),
            'list' => $dues->map(fn (object $r) => [trim(($r->flat->block === null ? '' : $r->flat->block.', ').$r->flat->number), (int) $r->owed])->values()->all(),
        ]];
    }

    /** What the person who publishes has before the eyes, as one word. @param array{figures: array<string, mixed>, owing: array<string, mixed>} $now */
    public static function seal(array $now): string
    {
        return hash('sha256', (string) json_encode([self::sorted($now['figures']), self::sorted($now['owing'])], JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<string, mixed>  $data  words, show_flats, seen (the seal of what was on the page)
     *
     * @throws FlatException month, empty, mobile, changed
     */
    public static function publish(Business $business, string $ym, array $data, string $userId): FlatMonthAccount
    {
        return self::under($business, function () use ($business, $ym, $data, $userId) {
            in_array($ym, self::offered($business), true) || throw self::no('month', [], 'month');
            MobileText::has($data['words'] ?? null) && throw self::no('mobile', [], 'words');
            $now = self::read($business, $ym);
            Figures::isEmpty($now['figures']) && throw self::no('empty', ['month' => Months::label($ym)], 'month');
            ($data['seen'] ?? null) === self::seal($now) || throw self::no('changed');
            $show = (bool) ($data['show_flats'] ?? false) && Access::allows('community.building.charge.view');
            $show || $now['owing']['list'] = [];
            $old = self::query($business)->where('month', Months::first($ym))->where('state', FlatMonthAccount::PUBLISHED)->lockForUpdate()->first();
            $old?->forceFill(['state' => FlatMonthAccount::REPLACED, 'closed_by' => $userId, 'closed_at' => now()])->save();
            $row = (new FlatMonthAccount)->forceFill(['business_id' => $business->getKey(), 'month' => Months::first($ym), 'version' => 1 + (int) self::query($business)->where('month', Months::first($ym))->max('version'), 'state' => FlatMonthAccount::PUBLISHED,
                'figures' => $now['figures'], 'owing' => $now['owing'], 'show_flats' => $show, 'words' => filled($data['words'] ?? null) ? $data['words'] : null, 'published_by' => $userId, 'published_at' => now()]);
            $row->save();
            self::log('published', $row, ['replaced' => $old?->version, 'show_flats' => $show]);

            return $row;
        });
    }

    /** Written by mistake: nobody should go by it any more. It is kept. @throws FlatException not_published, reason */
    public static function withdraw(FlatMonthAccount $account, string $reason, string $userId): FlatMonthAccount
    {
        return self::under(Business::query()->findOrFail($account->business_id), function () use ($account, $reason, $userId) {
            $row = FlatMonthAccount::query()->withoutGlobalScope('business')->whereKey($account->getKey())->lockForUpdate()->firstOrFail();
            $row->isPublished() || throw self::no('not_published');
            mb_strlen(trim($reason)) >= 3 || throw self::no('reason', [], 'reason');
            $row->forceFill(['state' => FlatMonthAccount::WITHDRAWN, 'closed_by' => $userId, 'closed_at' => now(), 'close_reason' => mb_substr(trim($reason), 0, 200)])->save();
            self::log('withdrawn', $row, ['reason' => $row->close_reason]);

            return $row;
        });
    }

    public static function query(Business $business): Builder
    {
        return FlatMonthAccount::query()->withoutGlobalScope('business')->where('business_id', $business->getKey());
    }

    /**
     * Of these versions, those whose sums the books have moved away from. What
     * flats paid since is no change: the day stands beside it. The books are
     * only read again for a month up to whose last day something was written
     * after the version was made.
     *
     * @param  Collection<int, FlatMonthAccount>  $rows
     * @return list<string> ids
     */
    public static function stale(Business $business, Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }

        // Some minutes are laid on: a voucher may have been on its way.
        $slack = 600;
        $written = DB::table('ledger_entries')->where('business_id', $business->getKey())->where('posted_at', '>=', $rows->min('published_at')->copy()->subSeconds($slack))
            ->groupByRaw("to_char(entry_date, 'YYYY-MM')")->selectRaw("to_char(entry_date, 'YYYY-MM') as ym, max(posted_at) as at")->pluck('at', 'ym');

        return $rows->filter(function (FlatMonthAccount $row) use ($written, $business, $slack) {
            $last = $written->filter(fn ($at, $ym) => $ym <= $row->ym())->max();

            return $last !== null && strtotime($last.' UTC') >= $row->published_at->getTimestamp() - $slack && ! Figures::same((array) $row->figures, Figures::read($business, $row->ym()));
        })->map(fn (FlatMonthAccount $row) => (string) $row->getKey())->values()->all();
    }

    /** The whole account as words, to copy into WhatsApp. */
    public static function text(Business $business, FlatMonthAccount $account): string
    {
        $w = fn (string $key, array $with = []) => __('flat_notices.account.'.$key, $with);
        [$f, $o] = [$account->figures, $account->owing];
        $out = [$business->name, $w('of_month', ['month' => $account->monthLabel()]), '', $w('opening').': '.Figures::money($f['opening'])];

        foreach (['in', 'out'] as $side) {
            $out[] = $w($side).': '.Figures::money($f[$side.'_total']);

            foreach ($f[$side] as $head) {
                $out[] = '- '.Figures::name($head).': '.Figures::money($head['paisa']);
            }
        }

        $out[] = $w('closing').': '.Figures::money($f['closing']);
        $o['reserve'] === null || $out[] = $w('reserve').': '.Figures::money($o['reserve']);
        $out[] = self::owing($account);

        foreach ($account->show_flats ? $o['list'] : [] as [$flat, $paisa]) {
            $out[] = '- '.Display::digits((string) $flat).': '.Figures::money((int) $paisa);
        }

        return implode("\n", filled($account->words) ? [...$out, '', $account->words] : $out);
    }

    /** "৩ টা ফ্ল্যাটে মোট ৳৬,০০০ বাকি (২৩-১২-২০২৬ পর্যন্ত)". */
    public static function owing(FlatMonthAccount $account): string
    {
        $o = $account->owing;

        return (string) __($o['flats'] === 0 ? 'flat_notices.account.owing_none' : 'flat_notices.account.owing', ['n' => Display::number($o['flats']), 'sum' => Figures::money((int) $o['paisa']), 'date' => Display::date(CarbonImmutable::parse($o['on']))]);
    }

    /** Short, in the language of the papers of the association. */
    public static function sms(Business $business, FlatMonthAccount $account): string
    {
        $f = $account->figures;

        return BuildingSms::words($business, fn () => (string) __('flat_notices.account.sms', ['business' => mb_substr((string) $business->name, 0, 25), 'month' => $account->monthLabel(), 'in' => Reminders::sum($f['in_total']), 'out' => Reminders::sum($f['out_total']), 'closing' => Reminders::sum($f['closing'])]));
    }

    // ------------------------------------------------------------------- steps

    /** The database gives the keys of a row back in an order of its own. */
    private static function sorted(array $rows): array
    {
        array_is_list($rows) || ksort($rows);

        return array_map(fn ($v) => is_array($v) ? self::sorted($v) : $v, $rows);
    }

    /** One writer at a time for the accounts of a building. @param \Closure(): FlatMonthAccount $do */
    private static function under(Business $business, \Closure $do): FlatMonthAccount
    {
        return DB::transaction(function () use ($business, $do) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['flats.account:'.$business->getKey()]);

            return $do();
        });
    }

    /** @param array<string, string|int> $values */
    private static function no(string $reason, array $values = [], string $field = 'form'): FlatException
    {
        return new FlatException($reason, $values, $field, 'flat_notices');
    }

    /** @param array<string, mixed> $meta */
    private static function log(string $event, FlatMonthAccount $row, array $meta = []): void
    {
        Audit::record('community.building.notice.account_'.$event, $row, summary: __('flat_notices.audit.account_'.$event, ['month' => $row->monthLabel('bn'), 'version' => Display::digits((string) $row->version)], 'bn'), meta: ['version' => $row->version, 'month' => $row->ym()] + array_filter($meta, fn ($v) => $v !== null), business: (string) $row->business_id);
    }
}
