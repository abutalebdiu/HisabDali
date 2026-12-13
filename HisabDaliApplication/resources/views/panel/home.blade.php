{{--
    Panel dashboard (PG-W03). Money cards, the week chart, recent entries
    and dues are samples (marked so) until sales, purchases and the ledger
    are built; the team count, trial and first steps are real.
--}}
@php
    use App\Support\Display;

    $money = fn ($amount) => '৳ '.Display::digits(number_format((float) $amount));
    $en = app()->getLocale() === 'en';
    $user = auth()->user();
    $week = $sample['week'];
    $peak = max($week) ?: 1;
    $days = __('panel.dashboard.days');
    $today = now('Asia/Dhaka');
    $tones = [
        'emerald' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-amber-50 text-amber-700',
        'red' => 'bg-red-50 text-red-700',
        'sky' => 'bg-sky-50 text-sky-700',
    ];
    $kindTone = ['sale' => 'text-emerald-700', 'collection' => 'text-sky-700', 'expense' => 'text-amber-700', 'purchase' => 'text-gray-700'];
    $teamTotal = $staffActive + $staffInvited;
    $steps = [
        ['label' => __('panel.dashboard.business_made'), 'done' => true, 'url' => null],
        ['label' => __('panel.dashboard.step_staff'), 'done' => $teamTotal > 1, 'url' => Route::has('panel.staff.create') ? route('panel.staff.create') : null],
        ['label' => __('panel.dashboard.step_party'), 'done' => false, 'url' => null],
        ['label' => __('panel.dashboard.step_sale'), 'done' => false, 'url' => null],
    ];
    $doneSteps = count(array_filter($steps, fn ($s) => $s['done']));
@endphp

<x-layouts.panel :title="__('panel.menu.dashboard')">
    <div class="flex flex-wrap items-end justify-between gap-3 mb-5">
        <div>
            <h1 class="text-xl sm:text-2xl font-semibold">{{ __('panel.dashboard.hello', ['name' => $user?->name]) }}</h1>
            <p class="text-sm text-gray-500">{{ __('panel.dashboard.today', ['date' => Display::date($today)]) }} · {{ $business->name }}</p>
        </div>
        <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-600" title="{{ __('panel.sample_note') }}">
            @include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-3.5 w-3.5']) {{ __('panel.dashboard.sample') }}
        </span>
    </div>

    {{-- Money at a glance (sample) --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
        @foreach ($sample['cards'] as $card)
            <div class="card">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-sm text-gray-600">{{ __('panel.dashboard.'.$card['key']) }}</p>
                    <span class="h-8 w-8 rounded-lg grid place-items-center {{ $tones[$card['tone']] }}">@include('site.partials.icon', ['name' => $card['icon'], 'class' => 'h-4 w-4'])</span>
                </div>
                <p class="mt-2 text-xl sm:text-2xl font-semibold">{{ $money($card['amount']) }}</p>
                <p class="mt-1 text-xs text-gray-500">{{ __('panel.dashboard.'.$card['note']) }}</p>
            </div>
        @endforeach
    </div>

    {{-- Quick actions --}}
    <div class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-3">
        @php
            $quick = [
                ['label' => __('panel.dashboard.q_sale'), 'icon' => 'bag', 'url' => $guide ? route('panel.soon', 'type-0') : null],
                ['label' => __('panel.dashboard.q_expense'), 'icon' => 'doc', 'url' => \App\Support\Access\Access::allows('core.ledger.expense.view') ? route('panel.soon', 'expenses') : null],
                ['label' => __('panel.dashboard.q_collect'), 'icon' => 'cash', 'url' => \App\Support\Access\Access::allows('core.party.party.view') ? route('panel.soon', 'parties') : null],
                ['label' => __('panel.dashboard.q_staff'), 'icon' => 'users', 'url' => \App\Support\Access\Access::allows('core.business.member.create') ? route('panel.staff.create') : null],
            ];
        @endphp
        @foreach ($quick as $action)
            @if ($action['url'])
                <a href="{{ $action['url'] }}" class="card flex items-center gap-3 hover:border-emerald-300 py-3">
                    <span class="h-9 w-9 rounded-full bg-emerald-600 text-white grid place-items-center shrink-0">@include('site.partials.icon', ['name' => $action['icon'], 'class' => 'h-5 w-5'])</span>
                    <span class="text-sm font-medium">{{ $action['label'] }}</span>
                </a>
            @endif
        @endforeach
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">
        {{-- Week chart (sample) --}}
        <section class="card lg:col-span-2" aria-labelledby="week-title">
            <h2 id="week-title" class="font-semibold">{{ __('panel.dashboard.week') }}</h2>
            <div class="mt-4 h-44 grid grid-cols-7 items-end gap-2 sm:gap-4" role="img" aria-label="{{ __('panel.dashboard.week') }}">
                @foreach ($week as $i => $amount)
                    @php $day = $today->copy()->subDays(6 - $i); @endphp
                    <div class="flex flex-col items-center justify-end h-full gap-1">
                        <span class="text-[10px] sm:text-xs text-gray-500">{{ Display::digits(number_format($amount / 1000, 1)) }}{{ $en ? 'k' : 'হা' }}</span>
                        <div @class(['w-full rounded-t-md', 'bg-emerald-600' => $i === 6, 'bg-emerald-200' => $i !== 6]) style="height: {{ max(6, round($amount / $peak * 100)) }}%"></div>
                        <span class="text-xs text-gray-600">{{ $days[($day->dayOfWeek + 1) % 7] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Team (real) and first steps (real) --}}
        <section class="card" aria-labelledby="steps-title">
            <h2 id="steps-title" class="font-semibold">{{ __('panel.dashboard.steps') }}</h2>
            <div class="mt-2 h-2 rounded-full bg-gray-100 overflow-hidden"><div class="h-full bg-emerald-600" style="width: {{ round($doneSteps / count($steps) * 100) }}%"></div></div>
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
                            <span class="ml-auto text-[10px] rounded bg-gray-100 px-1.5 py-0.5 text-gray-500">{{ __('panel.dashboard.step_soon') }}</span>
                        @endif
                    </li>
                @endforeach
            </ol>

            <div class="mt-4 pt-4 border-t border-gray-100 flex items-center justify-between gap-2">
                <div>
                    <p class="text-sm font-medium">{{ __('panel.dashboard.team') }}</p>
                    <p class="text-xs text-gray-500">{{ __('panel.dashboard.team_line', ['active' => Display::number($staffActive), 'invited' => Display::number($staffInvited)]) }}</p>
                </div>
                @allowed('core.business.member.view')
                <a href="{{ route('panel.staff.index') }}" class="btn-secondary !px-3 !py-1.5">{{ __('panel.dashboard.team_manage') }}</a>
                @endallowed
            </div>
        </section>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <section class="card p-0" aria-labelledby="recent-title">
            <h2 id="recent-title" class="font-semibold px-4 pt-4">{{ __('panel.dashboard.recent') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($sample['recent'] as $row)
                    <li class="px-4 py-3 flex items-center gap-3 text-sm">
                        <span class="w-12 text-xs text-gray-500">{{ Display::digits($row['time']) }}</span>
                        <span class="flex-1 min-w-0">
                            <span class="block truncate">{{ $row['party'] }}</span>
                            <span class="text-xs {{ $kindTone[$row['kind']] }}">{{ __('panel.dashboard.kinds.'.$row['kind']) }}</span>
                        </span>
                        <span class="font-medium">{{ $money($row['amount']) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="card p-0" aria-labelledby="dues-title">
            <h2 id="dues-title" class="font-semibold px-4 pt-4">{{ __('panel.dashboard.top_dues') }}</h2>
            <ul class="mt-2 divide-y divide-gray-100">
                @foreach ($sample['top_dues'] as $row)
                    <li class="px-4 py-3 flex items-center gap-3 text-sm">
                        <span class="h-9 w-9 rounded-full bg-red-50 text-red-700 grid place-items-center font-semibold shrink-0">{{ mb_substr($row['name'], 0, 1) }}</span>
                        <span class="flex-1 min-w-0">
                            <span class="block truncate">{{ $row['name'] }}</span>
                            <span class="text-xs text-gray-500">{{ __('panel.dashboard.days_due', ['days' => Display::number($row['days'])]) }}</span>
                        </span>
                        <span class="font-medium text-red-700">{{ $money($row['amount']) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    <p class="mt-4 text-xs text-gray-500">{{ __('panel.sample_note') }}</p>
</x-layouts.panel>
