{{--
    M23.03 Panel dashboard (PG-W03). Added by hand; replaces resources/views/panel/home.blade.php
    (sample figures). Greeting, period chips (only the period-aware cards follow them),
    the registry cards in registry order (totals, amount_rows, list), quick actions,
    first steps and the team. A card that failed shows MSG-M23.03-02 with its code.
    Data from App\Modules\Reports\Controllers\DashboardController.
--}}
@php
    use App\Modules\Reports\Support\ReportPeriod;
    use App\Support\Display;

    $user = auth()->user();
    $today = now('Asia/Dhaka');
    $doneSteps = count(array_filter($steps, fn ($s) => $s['done']));
    $toneText = ['good' => 'text-emerald-700', 'bad' => 'text-red-700', 'muted' => 'text-gray-400 line-through'];
    $chip = fn (bool $on) => $on
        ? 'shrink-0 rounded-full border px-3 py-1.5 text-sm border-emerald-600 bg-emerald-50 text-emerald-800 font-medium'
        : 'shrink-0 rounded-full border px-3 py-1.5 text-sm border-gray-200 text-gray-700 hover:border-gray-300';
@endphp

<x-layouts.panel :title="__('panel.menu.dashboard')">
    @include('notifications::partials.pinned', ['panel' => true])
    <div class="flex flex-wrap items-end justify-between gap-3 mb-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('panel.dashboard.hello', ['name' => $user?->name]) }}</h1>
            <p class="text-sm text-gray-500">{{ __('panel.dashboard.today', ['date' => Display::date($today)]) }} · {{ $business->name }}</p>
        </div>
        @if ($reportsUrl)
            <a href="{{ $reportsUrl }}" class="btn-secondary">@include('site.partials.icon', ['name' => 'chart', 'class' => 'h-4 w-4']) {{ __('reports.dashboard.all_reports') }}</a>
        @endif
    </div>

    {{-- M22.07 (batch 49): only while the SMS of the business are nearly or fully used up. --}}
    @include('sms::partials.balance_card', ['only_low' => true])

    @if ($hasPeriodCards)
        <form method="GET" action="{{ url()->current() }}" class="mb-3">
            <div class="flex gap-2 overflow-x-auto pb-1" role="group" aria-label="{{ __('reports.period.label') }}">
                @foreach (ReportPeriod::presets() as $p)
                    @if ($p !== 'custom')
                        <button type="submit" name="period" value="{{ $p }}" class="{{ $chip($period->preset === $p) }}">{{ __('reports.presets.'.$p) }}</button>
                    @endif
                @endforeach
            </div>
            <details class="mt-2" @if ($period->preset === 'custom' || $period->error) open @endif>
                <summary class="text-sm text-emerald-700 cursor-pointer">{{ __('reports.presets.custom') }}</summary>
                <div class="mt-2 flex flex-wrap items-end gap-2">
                    <div>
                        <label for="db_from" class="label">{{ __('reports.from') }}</label>
                        <input type="date" id="db_from" name="from" value="{{ $period->from->toDateString() }}" max="{{ $today->toDateString() }}" class="input">
                    </div>
                    <div>
                        <label for="db_to" class="label">{{ __('reports.to') }}</label>
                        <input type="date" id="db_to" name="to" value="{{ $period->to->toDateString() }}" max="{{ $today->toDateString() }}" class="input">
                    </div>
                    <button type="submit" name="period" value="custom" class="btn-secondary">{{ __('reports.show') }}</button>
                </div>
            </details>
        </form>
        @if ($period->error)
            <p class="card !py-2 text-red-700 mb-3" role="alert">{{ __('reports.period.errors.'.$period->error, ['years' => Display::number(\App\Modules\Reports\Support\ReportSettings::get('report.max_years'))]) }}</p>
        @endif
    @endif

    <p class="text-xs text-gray-500 mb-3">{{ __('reports.dashboard.as_of', ['time' => Display::digits($period->asOf->format('d-m-Y H:i'))]) }}@if ($hasPeriodCards) · {{ $period->label() }}@endif</p>

    @if ($firstEntry)
        <p class="card !py-3 mb-4 text-sm text-gray-700">{{ __('reports.dashboard.first_entry') }}</p>
    @endif

    @if ($cards === [])
        <p class="card text-gray-600 mb-4">{{ __('reports.dashboard.no_cards') }}</p>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($cards as $card)
            @php
                $e = $card['entry'];
                $d = $card['data'];
                $wide = $e['widget'] === 'totals';
            @endphp
            <section @class(['card', 'lg:col-span-2' => $wide]) aria-labelledby="card-{{ $loop->index }}">
                <div class="flex items-center justify-between gap-2">
                    <h2 id="card-{{ $loop->index }}" class="font-semibold">{{ $e['label'] }}</h2>
                    @if ($e['open_url'])
                        <a href="{{ $e['open_url'] }}" class="btn-link">{{ __('reports.dashboard.open') }}</a>
                    @endif
                </div>

                @if ($card['status'] === 'error')
                    <p class="mt-2 text-sm text-red-700" role="alert">{{ __('reports.dashboard.card_failed', ['trace' => $card['trace']]) }}</p>
                @elseif (! $e['money_visible'] && ($d['empty'] ?? false))
                    <p class="mt-2 text-sm text-gray-600">{{ __('reports.money_hidden') }}</p>
                @elseif ($e['widget'] === 'totals')
                    @if (($d['figures'] ?? []) === [])
                        <p class="mt-2 text-sm text-gray-600">{{ __('reports.cards.empty') }}</p>
                    @else
                        <div class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-3">
                            @foreach ($d['figures'] as $f)
                                <div class="rounded-lg bg-gray-50 px-3 py-2">
                                    <p class="text-sm text-gray-600">{{ $f['label'] }}</p>
                                    <p class="mt-1 text-xl font-semibold break-words {{ $toneText[$f['tone'] ?? ''] ?? '' }}">{{ $f['value'] }}</p>
                                    @if (! empty($f['sub']))
                                        <p class="text-xs text-gray-500">{{ $f['sub'] }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                @elseif ($e['widget'] === 'amount_rows')
                    <ul class="mt-2 divide-y divide-gray-100">
                        @forelse ($d['rows'] ?? [] as $row)
                            <li class="flex items-center justify-between gap-3 py-2 text-sm">
                                <span @class(['min-w-0', 'font-semibold' => $row['strong'] ?? false])>
                                    @if (! empty($row['url']))<a href="{{ $row['url'] }}" class="hover:underline">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif
                                    @if (! empty($row['sub']))<span class="block text-xs text-gray-500">{{ $row['sub'] }}</span>@endif
                                </span>
                                @if (($row['amount'] ?? null) !== null)
                                    <span @class(['shrink-0 text-right break-all', 'font-semibold text-base' => $row['strong'] ?? false, 'text-red-700' => ($row['tone'] ?? null) === 'bad'])>{{ $row['amount'] }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="py-2 text-sm text-gray-600">{{ __('reports.cards.empty') }}</li>
                        @endforelse
                    </ul>
                @else
                    <ul class="mt-2 divide-y divide-gray-100">
                        @forelse ($d['rows'] ?? [] as $row)
                            <li class="flex items-center gap-3 py-2 text-sm">
                                <span class="flex-1 min-w-0">
                                    @if (! empty($row['url']))
                                        <a href="{{ $row['url'] }}" class="block truncate hover:underline {{ $toneText[$row['tone'] ?? ''] ?? '' }}">{{ $row['title'] }}</a>
                                    @else
                                        <span class="block truncate {{ $toneText[$row['tone'] ?? ''] ?? '' }}">{{ $row['title'] }}</span>
                                    @endif
                                    @if (! empty($row['sub']))
                                        <span class="block text-xs text-gray-500 truncate">{{ $row['sub'] }}</span>
                                    @endif
                                </span>
                                @if (($row['amount'] ?? null) !== null)
                                    <span class="shrink-0 font-medium">{{ $row['amount'] }}</span>
                                @endif
                            </li>
                        @empty
                            <li class="py-2 text-sm text-gray-600">{{ __('reports.cards.empty') }}</li>
                        @endforelse
                    </ul>
                    @if (! empty($d['more']))
                        @if (! empty($d['more_url']))
                            <a href="{{ $d['more_url'] }}" class="btn-link mt-1 inline-block">{{ $d['more'] }}</a>
                        @else
                            <p class="mt-1 text-xs text-gray-500">{{ $d['more'] }}</p>
                        @endif
                    @endif
                @endif

                @if (! empty($d['note']))
                    <p class="mt-2 text-xs text-gray-500">{{ $d['note'] }}</p>
                @endif
            </section>
        @endforeach
    </div>

    {{-- Quick actions (kept from the first dashboard; only the pages this person may open). --}}
    @if ($quick !== [])
        <h2 class="mt-6 mb-2 text-sm font-semibold text-gray-500">{{ __('panel.dashboard.quick') }}</h2>
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            @foreach ($quick as $action)
                <a href="{{ $action['url'] }}" class="card flex items-center gap-3 hover:border-emerald-300 py-3">
                    <span class="h-9 w-9 rounded-full bg-emerald-600 text-white grid place-items-center shrink-0">@include('site.partials.icon', ['name' => $action['icon'], 'class' => 'h-5 w-5'])</span>
                    <span class="text-sm font-medium">{{ $action['label'] }}</span>
                </a>
            @endforeach
        </div>
    @endif

    {{-- First steps and the team (kept from the first dashboard). --}}
    <section class="card mt-4" aria-labelledby="steps-title">
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <h2 id="steps-title" class="font-semibold">{{ __('panel.dashboard.steps') }}</h2>
                <div class="mt-2 h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-full bg-emerald-600" style="width: {{ round($doneSteps / max(1, count($steps)) * 100) }}%"></div></div>
                <ol class="mt-3 space-y-2 text-sm">
                    @foreach ($steps as $step)
                        <li class="flex items-center gap-2">
                            @if ($step['done'])
                                <span class="h-5 w-5 rounded-full bg-emerald-600 text-white grid place-items-center">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-3 w-3'])</span>
                                <span class="text-gray-500 line-through">{{ $step['label'] }}</span>
                            @elseif ($step['url'])
                                <span class="h-5 w-5 rounded-full border-2 border-emerald-600"></span>
                                <a href="{{ $step['url'] }}" class="text-emerald-700 font-medium hover:underline">{{ $step['label'] }}</a>
                            @else
                                <span class="h-5 w-5 rounded-full border-2 border-gray-300"></span>
                                <span>{{ $step['label'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
            <div class="sm:border-l sm:border-gray-100 sm:pl-4 flex items-center justify-between gap-2">
                <div>
                    <p class="text-sm font-medium">{{ __('panel.dashboard.team') }}</p>
                    <p class="text-xs text-gray-500">{{ __('panel.dashboard.team_line', ['active' => Display::number($staffActive), 'invited' => Display::number($staffInvited)]) }}</p>
                </div>
                @allowed('core.business.member.view')
                <a href="{{ route('panel.staff.index') }}" class="btn-secondary !px-3 !py-1.5">{{ __('panel.dashboard.team_manage') }}</a>
                @endallowed
            </div>
        </div>
    </section>
</x-layouts.panel>
