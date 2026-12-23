{{-- M44.06 "সামনে কী আছে" (/panel/travel_reminders): groups that leave and come back, papers, instalments. Needs what TravelReminderController::index gives. Added by hand (batch 28). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\TravelReminders\Support\Ahead; use App\Modules\TravelReminders\Support\Gather; use App\Support\Access\Access; use App\Support\Display;
    $packages = Access::allows('service.travel.package.view');
    $when = fn (int $n, string $what) => match (true) { $n < 0 => __('travel_reminders.when.'.$what.'_over', ['n' => Display::number(-$n)]), $n === 0 => __('travel_reminders.when.today'), $n === 1 => __('travel_reminders.when.tomorrow'), default => __('travel_reminders.when.days', ['n' => Display::number($n)]) };
@endphp
<x-layouts.panel :title="__('travel_reminders.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('travel_reminders.title') }}</h1>
    @include('travel_reminders::partials.nav', ['at' => 'index'])
    @if ($tell > 0)<p class="mb-4"><a href="{{ route('panel.travel_reminders.tell') }}" class="btn-primary">{{ trans_choice('travel_reminders.tell_now', $tell, ['n' => Display::number($tell)]) }}</a></p>@endif

    <div class="mb-3 flex flex-wrap items-center gap-2 text-sm" role="group" aria-label="{{ __('travel_reminders.span_label') }}">
        @foreach ($spans as $span)<a href="{{ route('panel.travel_reminders.index', ['days' => $span]) }}" @if ($span === $days) aria-current="true" @endif @class(['rounded-full border px-3 py-1', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $span === $days, 'border-gray-200 bg-white text-gray-700' => $span !== $days])>{{ __('travel_reminders.span', ['n' => Display::number($span)]) }}</a>@endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card" aria-labelledby="leaving-title"><h2 id="leaving-title" class="font-semibold">{{ __('travel_reminders.leaving') }}</h2>
            @if ($leaving === [])<p class="mt-1 text-sm text-gray-600">{{ __('travel_reminders.none_leaving', ['n' => Display::number($days)]) }}</p>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($leaving as $row)
                        @php $group = $row['group']; @endphp
                        <li class="py-3">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 font-medium">@if ($packages)<a href="{{ route('panel.travel_packages.groups.show', $group) }}" class="hover:underline">{{ $group->name }}</a>@else{{ $group->name }}@endif<span class="block text-sm font-normal text-gray-600">{{ $group->daysText() }}</span></p>
                                <span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs', 'bg-rose-50 text-rose-800' => $row['left'] < 0, 'bg-amber-50 text-amber-900' => $row['left'] >= 0 && $row['left'] <= 7, 'bg-gray-100 text-gray-800' => $row['left'] > 7])>{{ $when($row['left'], 'leave') }}</span>
                            </div>
                            @if ($row['left'] < 0)<p class="mt-1 text-sm text-rose-700">{{ __('travel_reminders.not_set_out') }}</p>@endif
                            <p class="mt-1 text-sm">{{ __('travel_reminders.people', ['n' => Display::number($row['people'])]) }}@if ($row['lacking'] > 0) · <span class="text-amber-800">{{ __('travel_reminders.lacking', ['n' => Display::number($row['lacking'])]) }}</span>@elseif ($row['people'] > 0) · <span class="text-emerald-800">{{ __('travel_reminders.in_order') }}</span>@endif</p>
                            <p class="text-sm text-gray-700">{{ __('travel_reminders.gather') }}: {{ Gather::text($group) ?? __('travel_reminders.not_written') }}</p>
                            @if ($names && $row['lacking'] > 0)<p class="mt-2"><a href="{{ route('panel.travel_reminders.group', $group) }}" class="btn-secondary">{{ __('travel_reminders.missing.open') }}</a></p>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <div class="space-y-4">
            <section class="card" aria-labelledby="due-title"><h2 id="due-title" class="font-semibold">{{ __('travel_reminders.dues') }}</h2>
                <ul class="mt-1 divide-y divide-gray-100 text-sm">
                    @foreach (['late', 'today', 'soon'] as $key)<li><a href="{{ route('panel.travel_payments.index', ['state' => $key]) }}" class="flex justify-between gap-3 py-2 hover:underline"><span @class(['text-rose-700' => $key === 'late' && $dues[$key]['n'] > 0])>{{ __('travel_reminders.due.'.$key) }}: {{ __('travel_reminders.n_dues', ['n' => Display::number($dues[$key]['n'])]) }}</span><span class="shrink-0 font-medium">{{ Money::show($dues[$key]['paisa']) }}</span></a></li>@endforeach
                </ul></section>

            <section class="card" aria-labelledby="back-title"><h2 id="back-title" class="font-semibold">{{ __('travel_reminders.returning') }}</h2>
                @if ($returning === [])<p class="mt-1 text-sm text-gray-600">{{ __('travel_reminders.none_returning', ['n' => Display::number($days)]) }}</p>
                @else<ul class="divide-y divide-gray-100">@foreach ($returning as $row)<li class="flex items-start justify-between gap-3 py-2"><p class="min-w-0">@if ($packages)<a href="{{ route('panel.travel_packages.groups.show', $row['group']) }}" class="font-medium hover:underline">{{ $row['group']->name }}</a>@else<span class="font-medium">{{ $row['group']->name }}</span>@endif<span class="block text-sm text-gray-600">{{ __('travel_reminders.back_on', ['date' => Display::date($row['group']->returns_on)]) }}</span></p><span class="shrink-0 text-sm">{{ $when($row['left'], 'back') }}</span></li>@endforeach</ul>@endif
            </section>

            @if ($names && $ending->isNotEmpty())
                <section class="card" aria-labelledby="ending-title"><h2 id="ending-title" class="font-semibold">{{ __('travel_reminders.ending', ['n' => Display::number($set['ending_days'])]) }}</h2>
                    <ul class="divide-y divide-gray-100">
                        @foreach ($ending as $person)
                            <li class="flex items-start justify-between gap-3 py-2"><p class="min-w-0"><a href="{{ route('panel.travellers.show', $person) }}" class="font-medium hover:underline">{{ $person->displayName() }}</a>
                                <span class="block text-sm text-gray-700">@foreach (['passport', 'visa'] as $paper)@php $until = $person->{$paper.'_until'}; @endphp @if ($until !== null && $until->toDateString() >= $today && Ahead::left($until) <= (int) $set['ending_days'])<span class="mr-2 inline-block">{{ __('travel_reminders.ends.'.$paper, ['date' => Display::date($until)]) }}</span>@endif @endforeach</span></p>
                                @if ($call && $person->party?->mobile)<a href="tel:{{ $person->party->mobile }}" class="btn-secondary shrink-0 !px-3 !py-1">{{ __('travel_reminders.call') }}</a>@endif</li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-sm"><a href="{{ route('panel.travellers.index', ['show' => 'ending']) }}" class="underline">{{ __('travel_reminders.ending_all') }}</a></p></section>
            @endif
        </div>
    </div>
</x-layouts.panel>
