{{--
    M38.02 The list of one day (/panel/daily_deposits?day=…): every driver with
    his vehicle, what is due, what came in, what is still owed, and a box for
    the amount; all boxes are saved with one button. Made for one hand on a
    phone: the button stays at the bottom of the screen. "Whole amount" fills
    the box (with javascript at once, without it the page comes back filled).
    Needs $day, $today, $first, $open, $lock, $settings, $rows (DayList),
    $sums, $accounts, $failed, $asks and $lateDays (a day that is over, M38.05). Added by hand (batch 21).
--}}
@php
    use App\Modules\DailyDeposits\Controllers\DailyDepositController as Page; use App\Modules\DailyDeposits\Models\DailyDay; use App\Modules\DailyDeposits\Support\DailySettings; use App\Modules\DailyDeposits\Support\DayList;
    use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon; use Illuminate\Support\Str;
    $date = Carbon::parse($day);
    $go = fn (string $d) => route('panel.daily_deposits.index', ['day' => $d]);
    $may = $open && Access::allows('transport.collection.deposit.create');
    $due = array_sum(array_column($rows, 'due'));
    $left = array_sum(array_column($rows, 'left'));
    $waiting = count(array_filter($rows, fn ($r) => $r['left'] > 0));
    $owed = array_sum(array_map(fn ($now) => max(0, $now), array_column($rows, 'now', 'person')));
    $mayLet = Access::allows('transport.collection.waiver.create') || Access::allows('transport.collection.write_off.create');
    $none = count(array_filter($rows, fn ($r) => $r['row']->mode === DailyDay::NONE));
@endphp
<x-layouts.panel :title="__('daily_deposits.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('daily_deposits.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('daily_deposits.intro') }}</p>
    @include('daily_deposits::partials.nav', ['at' => 'list'])
    {{-- Batch 26 (M40.03): a bus with a sheet on the same day. --}}
    @include('city_bus::partials.deposit_warn', ['day' => is_string($day) ? $day : $day->toDateString()])

    <form method="GET" action="{{ route('panel.daily_deposits.index') }}" class="card mb-3 flex flex-wrap items-end gap-2 !p-3">
        <a href="{{ $go($date->copy()->subDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.day_before') }}">←</a>
        <div class="min-w-0 flex-1 sm:flex-none"><label for="list_day" class="label">{{ __('daily_deposits.week.'.strtolower($date->format('D'))) }}@if ($day === $today), {{ __('daily_deposits.today') }}@endif</label><input type="date" id="list_day" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div>
        @if ($day < $today)<a href="{{ $go($date->copy()->addDay()->toDateString()) }}" class="btn-secondary" aria-label="{{ __('daily_deposits.day_after') }}">→</a>@endif
        <button type="submit" class="btn-secondary">{{ __('daily_deposits.open') }}</button>
        @if ($day !== $today)<a href="{{ route('panel.daily_deposits.index') }}" class="btn-link">{{ __('daily_deposits.today') }}</a>@endif
    </form>

    @foreach (['rows', 'day'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($failed > 0)<p class="card error mb-3 !mt-0" role="alert">{{ __('daily_deposits.day_failed', ['count' => Display::number($failed)]) }}</p>@endif
    @if ($lock !== null && $day <= $lock)<p class="card mb-3 text-sm text-gray-700">{{ __('daily_deposits.errors.locked', ['date' => Display::date(Carbon::parse($lock))]) }}</p>
    @elseif (! $open)<p class="card mb-3 text-sm text-gray-700">{{ __('daily_deposits.errors.too_old', ['days' => Display::number($settings['back_days'])]) }}</p>@endif

    <dl class="mb-3 grid grid-cols-3 gap-2 text-sm">
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.figures.due') }}</dt><dd class="text-base font-semibold sm:text-xl">{{ Money::show($due) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.figures.in') }}</dt><dd class="text-base font-semibold text-emerald-700 sm:text-xl">{{ Money::show($sums['total']) }}</dd></div>
        <div class="card !p-3"><dt class="text-gray-600">{{ __('daily_deposits.figures.left') }}</dt><dd class="text-base font-semibold text-rose-700 sm:text-xl">{{ Money::show($left) }}</dd>@if ($waiting > 0)<dd class="text-xs text-gray-500">{{ __('daily_deposits.people', ['count' => Display::number($waiting)]) }}</dd>@endif</div>
    </dl>

    {{-- Batch 22 (M38.03): with what was owed before. --}}
    @if ($owed > 0)<p class="mb-3 text-sm text-gray-700">{{ __('daily_arrears.see_line', ['amount' => Money::show($owed)]) }} <a href="{{ route('panel.daily_arrears.index', array_filter(['day' => $day === $today ? null : $day])) }}" class="btn-link !px-0">{{ __('daily_arrears.see') }}</a></p>@endif

    @if ($none > 0)
        <p class="card mb-3 text-sm text-amber-800">{{ __('daily_deposits.no_target_yet', ['count' => Display::number($none)]) }} @allowed('transport.collection.target.manage')<a href="{{ route('panel.daily_targets.index') }}" class="underline">{{ __('daily_deposits.write_targets') }}</a>@endallowed</p>
    @endif

    @if ($rows === [])
        <div class="card text-gray-600">
            <p>{{ __('daily_deposits.nobody') }}</p>
            <p class="mt-2 flex flex-wrap gap-2">
                @if (Access::allows('transport.vehicle.duty.view') && Route::has('panel.vehicle_duties.index'))<a href="{{ route('panel.vehicle_duties.index') }}" class="btn-secondary">{{ __('daily_deposits.to_duties') }}</a>@endif
                @allowed('transport.collection.target.view')<a href="{{ route('panel.daily_targets.index') }}" class="btn-secondary">{{ __('daily_deposits.nav.targets') }}</a>@endallowed
            </p>
        </div>
    @else
        <form method="POST" action="{{ route('panel.daily_deposits.store') }}" novalidate id="deposit-list">
            @csrf
            <input type="hidden" name="day" value="{{ $day }}">
            {{-- Enter in a box saves the list; it must not press the first button of a row. --}}
            <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true">{{ __('daily_deposits.save') }}</button>
            @if ($may && $lateDays > 0)
                <div class="card mb-3 border-amber-300 !p-3" id="late">
                    <label for="late_reason" class="label">{{ __('daily_backdated.ask') }}@if ($asks) <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span>@endif</label>
                    <input type="text" id="late_reason" name="late_reason" value="{{ old('late_reason') }}" maxlength="{{ (int) DailySettings::get('note') }}" @class(['input', 'input-error' => $errors->has('late_reason')])>
                    <p class="help">{{ __('daily_backdated.ask_help', ['days' => Display::number($lateDays)]) }}</p>
                    @error('late_reason')<p class="error" role="alert">{{ $message }}</p>@enderror
                </div>
            @endif
            <ul class="card divide-y divide-gray-100 p-0">
                @foreach ($rows as $r)
                    @php
                        $row = $r['row']; $id = (string) $row->id; $name = "rows[{$id}]"; $old = "rows.{$id}";
                        $box = $may && ! ($row->stood() && $row->mode === DailyDay::VARIABLE);
                        $bad = $errors->first($old.'.amount');
                    @endphp
                    <li id="row-{{ $id }}" @class(['scroll-mt-4 px-3 py-3 sm:px-4', 'bg-rose-50' => $bad || $errors->has($old.'.day')])>
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                @if ($row->driver_id)<a href="{{ route('panel.daily_deposits.driver', $row->driver_id) }}" class="font-medium hover:underline">{{ $row->party?->name }}</a>@else<span class="font-medium">{{ $row->party?->name }}</span>@endif
                                <p class="text-xs text-gray-600">{{ $r['label'] }}@if ($row->shift !== 'full') · {{ __('daily_deposits.shifts.'.$row->shift) }}@endif</p>
                            </div>
                            <div class="shrink-0 text-right text-sm">
                                @if ($row->stood())<p class="font-medium text-gray-700">{{ __('daily_deposits.did_not_run') }}</p><p class="text-xs text-gray-500">{{ __('daily_deposits.stood_reasons.'.$row->reason) }}</p>
                                @elseif ($r['due'] > 0)<p>{{ __('daily_deposits.due') }} <span class="font-semibold">{{ Money::show($r['due']) }}</span></p>
                                @else<p class="text-gray-600">{{ DayList::targetText($row->mode, $row->target_paisa) }}</p>@endif
                                @if ($row->by_hand && ! $row->stood())<p class="text-xs text-amber-700">{{ __('daily_deposits.other_amount', ['amount' => $row->target_paisa ? Money::show($row->target_paisa) : '—']) }}</p>@endif
                                @if ($r['paid'] > 0)<p class="text-emerald-700">{{ __('daily_deposits.came_in') }} <span class="font-semibold">{{ Money::show($r['paid']) }}</span></p>@endif
                            </div>
                        </div>
                        <p class="mt-0.5 text-xs">@include('daily_deposits::partials.owed', ['paisa' => $r['now']])@if ($r['before'] > 0) <span class="text-gray-500">({{ __('daily_deposits.from_before', ['amount' => Money::show($r['before'])]) }})</span>@endif</p>
                        @if ($row->late_days > 0)<p>{{ __('daily_backdated.day_changed') }}: @include('daily_deposits::partials.late', ['days' => $row->late_days, 'at' => $row->hand_at, 'name' => $row->changer?->name, 'reason' => $row->late_reason])</p>@endif
                        @foreach ($row->letOffs as $line)<p class="text-xs">@include('daily_deposits::partials.let_line', ['ofDay' => false])</p>@endforeach
                        @if ($r['written_off'] > 0)<p class="text-xs text-violet-800">{{ __('daily_arrears.let.gone', ['amount' => Money::show($r['written_off'])]) }}</p>@endif
                        @if ($mayLet && $r['left'] > 0 && $r['now'] > 0 && $row->driver_id)<p class="text-xs"><a href="{{ route('panel.daily_deposits.driver', [$row->driver_id, 'let' => $id]) }}#let-off" class="btn-link !px-0 text-xs">{{ __('daily_arrears.let.link') }}</a></p>@endif
                        @foreach ($r['warnings'] as $warning)<p class="text-xs text-amber-700">{{ $warning }}</p>@endforeach
                        @if ($row->note)<p class="text-xs text-gray-500">{{ $row->note }}</p>@endif
                        @if ($row->deposits->isNotEmpty())<ul class="mt-1 space-y-0.5 text-xs">@foreach ($row->deposits as $deposit)<li>@include('daily_deposits::partials.deposit_line')</li>@endforeach</ul>@endif

                        @if ($box)
                            <input type="hidden" name="{{ $name }}[key]" value="{{ old($old.'.key') ?? Str::uuid() }}">
                            <input type="hidden" name="{{ $name }}[seen]" value="{{ $r['paid'] }}">
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <input type="text" id="amount-{{ $id }}" name="{{ $name }}[amount]" value="{{ Display::number(old($old.'.amount')) }}" inputmode="decimal" enterkeyhint="next" autocomplete="off" placeholder="৳" aria-label="{{ __('daily_deposits.fields.amount') }}: {{ $row->party?->name }}" @class(['input !w-28 text-lg', 'input-error' => $bad]) data-amount>
                                @if (count($accounts) > 1)
                                    <select name="{{ $name }}[account_id]" class="input !w-auto max-w-[9rem] text-sm" aria-label="{{ __('daily_deposits.fields.account_id') }}: {{ $row->party?->name }}">@foreach ($accounts as $key => $label)<option value="{{ $key }}" @selected(old($old.'.account_id') === (string) $key)>{{ $label }}</option>@endforeach</select>
                                @endif
                                @if ($r['fill'] > 0)<button type="submit" name="fill" value="{{ $id }}:{{ $r['fill'] }}" data-fill="{{ Display::number(Page::short($r['fill'])) }}" class="btn-secondary !px-3">{{ __('daily_deposits.whole', ['amount' => Money::show($r['fill'])]) }}</button>@endif
                                @if ($r['all'] > 0)<button type="submit" name="fill" value="{{ $id }}:{{ $r['all'] }}" data-fill="{{ Display::number(Page::short($r['all'])) }}" class="btn-link !px-1 text-sm">{{ __('daily_deposits.with_old', ['amount' => Money::show($r['all'])]) }}</button>@endif
                            </div>
                        @endif
                        @if ($bad)<p class="error" role="alert">{{ $bad }}</p>@endif
                        @error($old.'.day')<p class="error" role="alert">{{ $message }}</p>@enderror

                        @if ($may)
                            <details class="mt-1 text-sm" @if ($errors->has($old.'.day')) open @endif>
                                <summary class="cursor-pointer py-1 text-xs text-gray-600">{{ $row->by_hand ? __('daily_deposits.change_again') : __('daily_deposits.did_not_run_or_less') }}</summary>
                                <div class="mt-1 flex flex-wrap items-center gap-2 rounded-lg bg-gray-50 p-2">
                                    <input type="text" name="{{ $name }}[note]" value="{{ old($old.'.note') }}" maxlength="{{ (int) DailySettings::get('note') }}" placeholder="{{ __('daily_deposits.fields.note') }}" aria-label="{{ __('daily_deposits.fields.note') }}" class="input text-sm">
                                    <select name="{{ $name }}[reason]" class="input !w-auto text-sm" aria-label="{{ __('daily_deposits.fields.reason') }}"><option value="">{{ __('daily_deposits.why') }}</option>@foreach ((array) DailySettings::get('stood_reasons') as $reason)<option value="{{ $reason }}" @selected(old($old.'.reason') === $reason)>{{ __('daily_deposits.stood_reasons.'.$reason) }}</option>@endforeach</select>
                                    <button type="submit" formaction="{{ route('panel.daily_deposits.stood', $row) }}" class="btn-secondary !px-3">{{ __('daily_deposits.did_not_run') }}</button>
                                    @if ($row->mode !== DailyDay::VARIABLE)
                                        <span class="basis-full"></span>
                                        <input type="text" name="{{ $name }}[due]" value="{{ Display::number(old($old.'.due')) }}" inputmode="decimal" autocomplete="off" placeholder="৳" class="input !w-28 text-sm" aria-label="{{ __('daily_deposits.fields.due') }}">
                                        <button type="submit" formaction="{{ route('panel.daily_deposits.change', $row) }}" class="btn-secondary !px-3">{{ __('daily_deposits.due_this_day') }}</button>
                                    @endif
                                    @if ($row->by_hand)<button type="submit" formaction="{{ route('panel.daily_deposits.again', $row) }}" class="btn-link">{{ __('daily_deposits.back_to_target') }}</button>@endif
                                </div>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($may)
                <div class="card sticky bottom-2 mt-3 flex items-center gap-3 !p-3 shadow-lg">
                    <button type="submit" class="btn-primary flex-1 py-3 text-base sm:flex-none sm:px-8">{{ __('daily_deposits.save') }}</button>
                    <p class="text-sm text-gray-700" aria-live="polite" data-sum hidden><span data-sum-text="{{ __('daily_deposits.typed') }}"></span></p>
                </div>
            @endif
        </form>
    @endif

    @if ($sums['total'] > 0)
        <div class="mt-4 grid gap-3 sm:grid-cols-2">
            @foreach (['accounts', 'people'] as $by)
                <section class="card !p-4" aria-labelledby="by-{{ $by }}">
                    <h2 id="by-{{ $by }}" class="mb-1 font-semibold">{{ __('daily_deposits.by.'.$by) }}</h2>
                    <ul class="text-sm">@foreach ($sums[$by] as $line)<li class="flex justify-between gap-3 py-0.5"><span>{{ $line['name'] }} <span class="text-xs text-gray-500">({{ Display::number($line['count']) }})</span></span><span class="font-medium">{{ Money::show($line['amount']) }}</span></li>@endforeach</ul>
                </section>
            @endforeach
        </div>
    @endif
    @if ($sums['other']->isNotEmpty())
        <section class="card mt-3 !p-4" aria-labelledby="other-title">
            <h2 id="other-title" class="mb-1 font-semibold">{{ __('daily_deposits.other_money') }}</h2>
            <ul class="space-y-1 text-sm">@foreach ($sums['other'] as $deposit)<li>{{ $deposit->party?->name }}: @include('daily_deposits::partials.deposit_line')</li>@endforeach</ul>
        </section>
    @endif

    @if ($sums['lets']->isNotEmpty())
        <section class="card mt-3 !p-4" aria-labelledby="lets-title">
            <h2 id="lets-title" class="mb-1 font-semibold">{{ __('daily_arrears.let.other_day') }}</h2>
            <ul class="space-y-1 text-sm">@foreach ($sums['lets'] as $line)<li>{{ $line->party?->name }}: @include('daily_deposits::partials.let_line', ['ofDay' => true])</li>@endforeach</ul>
        </section>
    @endif

    @if ($may && $rows !== [])
        <script>
            (() => {
                const form = document.getElementById('deposit-list');
                const boxes = [...form.querySelectorAll('[data-amount]')];
                const line = form.querySelector('[data-sum]');
                const bn = '০১২৩৪৫৬৭৮৯', isBn = document.documentElement.lang === 'bn';
                const number = (v) => parseFloat(v.replace(/[০-৯]/g, (d) => bn.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const sum = () => {
                    const filled = boxes.map((b) => number(b.value)).filter((n) => n > 0);
                    const show = (n) => isBn ? String(n).replace(/\d/g, (d) => bn[d]) : String(n);
                    line.hidden = filled.length === 0;
                    const text = line.querySelector('[data-sum-text]');
                    text.textContent = text.dataset.sumText.replace(':count', show(filled.length)).replace(':amount', show(Math.round(filled.reduce((a, n) => a + n, 0) * 100) / 100));
                };
                form.addEventListener('click', (e) => {
                    const button = e.target.closest('[data-fill]');
                    if (!button) return;
                    e.preventDefault();
                    button.closest('li').querySelector('[data-amount]').value = button.dataset.fill;
                    sum();
                });
                form.addEventListener('input', sum);
                let sent = false;
                form.addEventListener('submit', (e) => { if (sent) { e.preventDefault(); } sent = true; });
                window.addEventListener('pageshow', () => { sent = false; sum(); });
            })();
        </script>
    @endif
</x-layouts.panel>
