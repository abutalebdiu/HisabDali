{{-- M38.01 What each driver brings a day (/panel/daily_targets): first those without an amount, then all, and one change for many. Needs $missing, $rows (DayList::targets), $kinds, $kind, $today, $tomorrow. Added by hand (batch 21). --}}
@php
    use App\Modules\DailyDeposits\Models\DailyDay; use App\Modules\DailyDeposits\Controllers\DailyDepositController as Page; use App\Modules\DailyDeposits\Support\DayList; use App\Modules\DailyDeposits\Support\Targets;
    use App\Modules\Ledger\Support\Money; use App\Modules\Vehicles\Support\Vehicles; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('transport.collection.target.manage');
@endphp
<x-layouts.panel :title="__('daily_targets.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('daily_targets.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('daily_targets.intro') }}</p>
    @include('daily_deposits::partials.nav', ['at' => 'targets'])

    @if (count($kinds) > 1)
        <nav class="mb-3 flex flex-wrap gap-2 text-sm" aria-label="{{ __('daily_targets.kind') }}">
            <a href="{{ route('panel.daily_targets.index') }}" @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $kind === null, 'border-gray-200 bg-white text-gray-700' => $kind !== null])>{{ __('daily_targets.all') }}</a>
            @foreach ($kinds as $key => $count)<a href="{{ route('panel.daily_targets.index', ['kind' => $key]) }}" @if ($key === $kind) aria-current="page" @endif @class(['rounded-lg border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $kind, 'border-gray-200 bg-white text-gray-700' => $key !== $kind])>{{ Vehicles::kindLabel($key) }} ({{ Display::number($count) }})</a>@endforeach
        </nav>
    @endif
    @foreach (['rows', 'targets', 'deposit'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    @if ($missing !== [])
        <section class="card mb-4" aria-labelledby="missing-title">
            <h2 id="missing-title" class="font-semibold">{{ __('daily_targets.missing') }}</h2>
            <p class="mb-2 text-sm text-gray-600">{{ __('daily_targets.missing_help') }}</p>
            <form method="POST" action="{{ route('panel.daily_targets.store') }}" novalidate>
                @csrf
                <ul class="divide-y divide-gray-100">
                    @foreach ($missing as $m)
                        @php $id = (string) $m['duty']->id; $old = "rows.{$id}"; $mode = old($old.'.mode', DailyDay::FIXED); @endphp
                        <li class="flex flex-wrap items-center gap-2 py-3">
                            <div class="min-w-0 flex-1 basis-48"><p class="font-medium">{{ $m['name'] }}</p><p class="text-xs text-gray-600">{{ $m['label'] }}@if ($m['duty']->shift !== 'full') · {{ __('daily_deposits.shifts.'.$m['duty']->shift) }}@endif</p>@if ($m['last'])<p class="text-xs text-gray-500">{{ __('daily_targets.last', ['amount' => DayList::targetText(Targets::mode($m['last']), $m['last']->amount_paisa)]) }}</p>@endif</div>
                            @if ($may)
                                <input type="text" name="rows[{{ $id }}][amount]" value="{{ Display::number(old($old.'.amount', $m['last']?->amount_paisa ? Page::short($m['last']->amount_paisa) : null)) }}" inputmode="decimal" autocomplete="off" placeholder="৳" aria-label="{{ __('daily_targets.fields.amount') }}: {{ $m['name'] }}" @class(['input !w-28', 'input-error' => $errors->has($old.'.amount')])>
                                <select name="rows[{{ $id }}][mode]" class="input !w-auto text-sm" aria-label="{{ __('daily_targets.fields.mode') }}: {{ $m['name'] }}">@foreach ([DailyDay::FIXED, DailyDay::VARIABLE] as $key)<option value="{{ $key }}" @selected($mode === $key)>{{ __('daily_deposits.modes.'.$key) }}</option>@endforeach</select>
                                <a href="{{ route('panel.daily_targets.create', ['duty' => $id]) }}" class="btn-link text-sm">{{ __('daily_targets.weekdays_too') }}</a>
                                @error($old.'.amount')<p class="error basis-full">{{ $message }}</p>@enderror
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($may)
                    <div class="mt-2 flex flex-wrap items-end gap-3">
                        <x-form.date name="from" :label="__('daily_targets.fields.from')" :value="$today" required />
                        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                    </div>
                @endif
            </form>
        </section>
    @endif

    @if ($rows === [])
        @if ($missing === [])<div class="card text-gray-600"><p>{{ __('daily_targets.none') }}</p>@if (Access::allows('transport.vehicle.duty.view') && Route::has('panel.vehicle_duties.index'))<p class="mt-2"><a href="{{ route('panel.vehicle_duties.index') }}" class="btn-secondary">{{ __('daily_deposits.to_duties') }}</a></p>@endif</div>@endif
    @else
        <form method="POST" action="{{ route('panel.daily_targets.raise') }}" novalidate>
            @csrf
            @if ($kind)<input type="hidden" name="kind" value="{{ $kind }}">@endif
            <ul class="card divide-y divide-gray-100 p-0">
                @foreach ($rows as $r)
                    @php $t = $r['target']; $id = (string) $t->id; $days = Targets::weekdays($t); @endphp
                    <li class="flex items-start gap-3 px-3 py-3 sm:px-4">
                        @if ($may)<input type="checkbox" name="targets[]" value="{{ $id }}" class="mt-1 h-5 w-5 rounded border-gray-300 text-emerald-600" aria-label="{{ $r['name'] }}, {{ $r['label'] }}" @checked(in_array($id, (array) old('targets', []), true)) @disabled($r['now'] !== null && Targets::mode($r['now']) !== DailyDay::FIXED)>@endif
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('panel.daily_targets.show', $t) }}" class="font-medium hover:underline">{{ $r['name'] }}</a>
                            <p class="text-xs text-gray-600">{{ $r['label'] }}@if ($r['shift'] !== 'full') · {{ __('daily_deposits.shifts.'.$r['shift']) }}@endif</p>
                            @if (count($days) < 7)<p class="text-xs text-gray-500">{{ __('daily_targets.on_days', ['days' => collect($days)->map(fn ($d) => __('daily_deposits.week.'.$d))->join(', ')]) }}</p>@endif
                            @if ($r['idle'])<p class="text-xs text-amber-700">{{ __('daily_targets.idle') }}</p>@endif
                        </div>
                        <div class="shrink-0 text-right text-sm">
                            <p class="font-semibold">{{ $r['now'] ? DayList::targetText(Targets::mode($r['now']), $r['now']->amount_paisa) : '—' }}</p>
                            @if ($r['next'])<p class="text-xs text-sky-700">{{ __('daily_targets.next', ['from' => Display::date($r['next']->starts_on), 'amount' => DayList::targetText(Targets::mode($r['next']), $r['next']->amount_paisa)]) }}</p>
                            @elseif ($r['now']?->ends_on)<p class="text-xs text-gray-500">{{ __('daily_targets.until', ['day' => Display::date($r['now']->ends_on)]) }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($may)
                <section class="card mt-3" aria-labelledby="raise-title">
                    <h2 id="raise-title" class="font-semibold">{{ __('daily_targets.raise') }}</h2>
                    <p class="text-sm text-gray-600">{{ __('daily_targets.raise_help') }}</p>
                    <div class="mt-2 grid gap-3 sm:grid-cols-3">
                        <x-form.select name="how" :label="__('daily_targets.fields.how')" :options="__('daily_targets.hows')" value="more" required />
                        <x-form.number name="by" :label="__('daily_targets.fields.amount')" required />
                        <x-form.date name="from" id="raise_from" :label="__('daily_targets.fields.from')" :value="$tomorrow" required />
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-4">
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="all" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(old('all'))>{{ $kind ? __('daily_targets.every_kind', ['kind' => Vehicles::kindLabel($kind)]) : __('daily_targets.every') }}</label>
                        <button type="submit" class="btn-primary">{{ __('daily_targets.do_raise') }}</button>
                    </div>
                </section>
            @endif
        </form>
    @endif
</x-layouts.panel>
