<?php

namespace App\Modules\MessMoney\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Modules\Mess\Models\MessMember;
use App\Modules\Mess\Support\Mess;
use App\Modules\Mess\Support\MessException;
use App\Modules\Mess\Support\MessSettings;
use App\Modules\MessMoney\Models\MessMonth;
use App\Modules\MessMoney\Support\AccountSms;
use App\Modules\MessMoney\Support\MemberAccount;
use App\Modules\MessMoney\Support\MessCosts;
use App\Modules\MessMoney\Support\MonthBook;
use App\Modules\MessMoney\Support\MonthPaper;
use App\Modules\MessMoney\Support\Months;
use App\Modules\MessMoney\Support\Ways;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Support\Display;
use App\Support\FieldRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * M54.04 to M54.06 The rate and the account of everybody (/panel/mess_rate),
 * how costs are shared (/panel/mess_ways), finishing a month, its paper, who
 * gets and who owes, and sending the accounts (/panel/mess_months). By hand:
 * a month is worked out and closed, not typed into a form. Added by hand
 * (batch 33).
 */
class MessMonthController extends Controller
{
    use MessMoneyPages;

    public function rate(Request $request): View
    {
        $month = self::month($request);
        $book = MonthBook::read(self::business(), $month);

        return view('mess_money::rate', self::around($month) + ['book' => $book, 'changed' => $book['closed'] !== null && Months::changed(self::business(), $book['closed'])]);
    }

    public function index(): View
    {
        $closed = Months::all(self::business());

        return view('mess_money::months.index', ['waiting' => Months::waiting(self::business()), 'closed' => $closed, 'today' => Mess::today()]);
    }

    public function show(string $month): View
    {
        $book = $this->book($month);
        $closed = $book['closed'];

        return view('mess_money::months.show', self::around($month) + ['book' => $book, 'seen' => $closed === null ? Months::seen($book) : null, 'hurdles' => $closed === null ? Months::hurdles(self::business(), $month, $book) : [], 'changed' => $closed !== null && Months::changed(self::business(), $closed),
            'last' => $closed !== null && Months::last(self::business())?->is($closed), 'sms' => AccountSms::on(self::business()),
            // Who gets and who owes at this hour, as the books say it now.
            'settle' => $closed === null ? [] : self::settle()]);
    }

    public function close(Request $request, string $month): RedirectResponse
    {
        self::valid($month);
        $data = $request->validate(['seen' => ['required', 'string', 'size:64'], 'anyway' => ['nullable', 'boolean']]);

        return $this->trying(function () use ($request, $month, $data) {
            Months::close(self::business(), $month, $data['seen'], (bool) ($data['anyway'] ?? false), (string) $request->user()->getKey());

            return self::done('panel.mess_months.show', [$month], 'closed', ['month' => Months::label($month)]);
        });
    }

    public function open(Request $request, string $month): RedirectResponse
    {
        self::valid($month);
        $data = $request->validate(['why' => ['required', ...FieldRules::oneOf(Months::WHY)]], attributes: (array) __('mess_money.fields'));

        return $this->trying(function () use ($request, $month, $data) {
            Months::open(self::business(), $month, $data['why'], (string) $request->user()->getKey());

            return self::done('panel.mess_months.show', [$month], 'opened', ['month' => Months::label($month)]);
        });
    }

    public function paper(Request $request, string $month): Response
    {
        return MonthPaper::month(self::business(), $request->user(), $this->book($month), 'pdf');
    }

    public function export(Request $request, string $month): Response
    {
        return MonthPaper::month(self::business(), $request->user(), $this->book($month), 'xlsx');
    }

    /** The account of one member for a month: on the page, to print (?print=1) and as words to copy. */
    public function member(Request $request, string $month, string $member): View
    {
        self::valid($month);
        $business = self::business();
        $member = Mess::member($business, $member) ?? abort(404);
        $account = MemberAccount::of($business, $member, $month);

        if (! $request->boolean('print')) {
            return view('mess_money::months.member', self::around($month) + ['member' => $member, 'account' => $account, 'text' => MemberAccount::text($business, $account)]);
        }

        $layout = ['show_signature' => false] + PrintLayout::for($business, 'receipt', null, 'a5');

        return view('mess_money::print.member', ['layout' => $layout, 'title' => __('mess_money.months.paper', ['month' => Months::label($month)]), 'docNumber' => '', 'docDate' => PrintLayout::date($layout, now('Asia/Dhaka')), 'member' => $member, 'account' => $account]);
    }

    // ------------------------------------------------------------- how costs are shared

    public function ways(): View
    {
        $business = self::business();
        $month = Mess::thisMonth();
        $names = MessCosts::headings($business);
        // Headings with costs in the last months, and the usual ones of a mess.
        $used = \App\Modules\MessMoney\Support\MessBooks::costs($business, \Carbon\CarbonImmutable::parse($month.'-01')->subMonths(2)->toDateString(), Mess::today());
        $rows = [];

        foreach (Account::query()->whereIn('id', array_unique([...array_keys($used), ...array_keys(array_filter($names, fn (array $h) => in_array($h['code'], [Ways::BAZAR, ...MessCosts::USUAL], true)))]))->orderBy('code')->get() as $a) {
            $rows[(string) $a->getKey()] = ['name' => MonthBook::headName((string) $a->code, (string) $a->name_bn, (string) $a->name_en)] + Ways::of($business, (string) $a->getKey(), (string) $a->code);
        }

        uasort($rows, fn (array $a, array $b) => ($b['way'] === 'meal') <=> ($a['way'] === 'meal'));

        $members = self::shown($business);

        foreach ($rows as $id => $r) {
            $out = Ways::persons($business, $r['out']);
            $rows[$id]['out'] = $members->filter(fn (MessMember $m) => in_array((string) $m->party_id, $out, true))->map(fn (MessMember $m) => (string) $m->getKey())->values()->all();
        }

        return view('mess_money::ways', ['rows' => $rows, 'members' => $members, 'fallback' => collect(MonthBook::of($business, $month)['costs'])->where('fallback', true)->pluck('id')->all(), 'sms' => AccountSms::on($business)]);
    }

    public function saveWays(Request $request): RedirectResponse
    {
        $data = $request->validate(['ways' => ['required', 'array', 'max:200'], 'ways.*.way' => ['required', ...FieldRules::oneOf(Ways::ALL)], 'ways.*.by_days' => ['nullable', 'boolean'], 'ways.*.out' => ['nullable', 'array', 'max:200'], 'ways.*.out.*' => ['uuid'], 'sms_close' => ['nullable', 'boolean']], attributes: (array) __('mess_money.fields') + ['ways.*.way' => __('mess_money.fields.way')]);

        return $this->trying(function () use ($data) {
            $business = self::business();
            $mine = Account::query()->where('account_type', 'expense')->whereIn('id', array_filter(array_map(strval(...), array_keys($data['ways'])), \Illuminate\Support\Str::isUuid(...)))->pluck('code', 'id');
            $people = MessMember::query()->pluck('id')->map(strval(...))->all();
            $shown = self::shown($business)->map(fn (MessMember $m) => (string) $m->party_id)->all();
            $ways = [];

            foreach ($data['ways'] as $id => $w) {
                isset($mine[$id]) || throw new MessException('mess_money.errors.head', 'form');
                $now = Ways::of($business, (string) $id, (string) $mine[$id]);
                // Who left before this month is not on the page; the month he was here may still be open, so his mark stays.
                $kept = array_filter($now['out'], fn (string $m) => array_diff(Ways::persons($business, [$m]), $shown) !== []);
                $new = ['way' => $w['way'], 'by_days' => (bool) ($w['by_days'] ?? false), 'out' => array_values(array_unique([...$kept, ...array_intersect($w['out'] ?? [], $people)]))];

                // Untouched ones stay with what is usual.
                $new === array_diff_key($now, ['said' => 1]) || $ways[(string) $id] = $new;
            }

            $ways === [] || Ways::save($business, $ways);
            MessSettings::save($business, ['sms_close' => (bool) ($data['sms_close'] ?? false)]);

            return self::done('panel.mess_ways.edit', [], 'ways');
        });
    }

    // ------------------------------------------------------------- SMS

    public function sms(string $month): View
    {
        $row = $this->closedRow($month);

        return $this->smsPage($month, $row, AccountSms::people(self::business(), $row), null);
    }

    /** First what it says and takes, then with a yes the sending. */
    public function sendSms(Request $request, string $month): View|RedirectResponse
    {
        $row = $this->closedRow($month);
        $data = $request->validate(['pick' => ['required', 'array', 'max:'.MessSettings::get('members_max')], 'pick.*' => ['uuid'], 'yes' => ['nullable', 'boolean']], attributes: (array) __('mess_money.fields'));

        return $this->trying(function () use ($request, $month, $row, $data) {
            $plan = AccountSms::plan(self::business(), $row, array_values($data['pick']));

            if (! $request->boolean('yes')) {
                return $this->smsPage($month, $row, [], $plan);
            }

            $done = AccountSms::send(self::business(), $row, $plan, (string) $request->user()->getKey());
            $words = [__('mess_money.done.sms', ['n' => Display::number($done['sent'])]), $done['failed'] > 0 ? __('mess_money.done.sms_failed', ['n' => Display::number($done['failed'])]) : null, $done['empty'] ? __('mess_money.done.sms_empty') : null];

            return redirect()->route('panel.mess_months.show', $month)->with($done['failed'] > 0 || $done['empty'] ? 'error' : 'success', implode(' ', array_filter($words)));
        });
    }

    // ------------------------------------------------------------- inside

    private function smsPage(string $month, MessMonth $row, array $people, ?array $plan): View
    {
        return view('mess_money::months.sms', self::around($month) + ['row' => $row, 'people' => $people, 'plan' => $plan, 'on' => AccountSms::on(self::business()), 'open' => AccountSms::open(), 'hours' => AccountSms::hours()]);
    }

    private function closedRow(string $month): MessMonth
    {
        self::valid($month);

        return Months::closed(self::business(), $month) ?? abort(404);
    }

    /** @return array<string, mixed> */
    private function book(string $month): array
    {
        self::valid($month);

        return MonthBook::read(self::business(), $month);
    }

    /** The sums of this hour, the running month so far in them: what the page of paying back offers too. @return list<array{member_id: ?string, name: string, balance: int}> who gets first, the largest first */
    private static function settle(): array
    {
        return collect(MonthBook::of(self::business(), Mess::thisMonth())['people'])->map(fn (array $p) => ['member_id' => $p['member_id'], 'name' => $p['name'], 'balance' => $p['balance']])
            ->filter(fn (array $p) => $p['balance'] !== 0)->sortByDesc('balance')->values()->all();
    }

    /** Members on the page of the ways, a person once. @return \Illuminate\Support\Collection<int, MessMember> */
    private static function shown(\App\Models\Business $business): \Illuminate\Support\Collection
    {
        return Mess::here($business, Mess::thisMonth().'-01', Mess::today())->unique('party_id')->values();
    }

    private static function valid(string $month): void
    {
        abort_unless(preg_match('/^20\d\d-(0[1-9]|1[0-2])$/', $month) === 1 && $month <= Mess::thisMonth(), 404);
    }
}
