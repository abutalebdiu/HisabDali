{{-- M74.01 The week from Saturday: on a phone day by day, on a wider page as a table by day or by room. Written by hand (batch 43). Needs $days (day => lessons), $first, $last, $before, $after, $by, $mayManage, $today. --}}
@php
    use App\Modules\EduBatches\Support\Lessons; use App\Support\Display; use Carbon\CarbonImmutable;
    $date = fn (string $d) => Display::date(CarbonImmutable::parse($d)); $all = collect($days)->flatten(1);
    $rooms = $by === 'room' ? $all->map(fn ($l) => (string) Lessons::roomText($l->room))->unique()->sort(SORT_NATURAL)->values() : collect();
@endphp
<x-layouts.panel :title="__('coaching_batches.week_title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('coaching_batches.week_title') }}</h1><a class="btn-secondary" href="{{ route('panel.coaching_batches.print', ['from' => $first]) }}">{{ __('coaching_batches.buttons.print') }}</a></div>
    @include('edu_batches::partials.nav', ['at' => 'week'])
    <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
        <a class="btn-secondary" href="{{ route('panel.coaching_batches.week', ['from' => $before] + ($by === 'room' ? ['by' => 'room'] : [])) }}">← {{ __('coaching_batches.buttons.before') }}</a>
        <span class="font-medium">{{ __('coaching_batches.week_span', ['from' => $date($first), 'until' => $date($last)]) }}</span>
        <a class="btn-secondary" href="{{ route('panel.coaching_batches.week', ['from' => $after] + ($by === 'room' ? ['by' => 'room'] : [])) }}">{{ __('coaching_batches.buttons.after') }} →</a>
        @if ($today < $first || $today > $last)<a class="btn-link" href="{{ route('panel.coaching_batches.week') }}">{{ __('coaching_batches.buttons.this_week') }}</a>@endif
    </div>
    @if ($all->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('coaching_batches.none.week') }}</p>
    @else
        <div class="space-y-3 sm:hidden">@foreach ($days as $d => $list)<section class="card"><h2 @class(['font-semibold', 'text-emerald-800' => $d === $today])>{{ __('coaching_batches.weekdays.'.Lessons::weekday($d)) }}, {{ $date($d) }}</h2>
            @forelse ($list as $l)<div class="mt-2 border-t border-gray-100 pt-2">@include('edu_batches::partials.lesson', ['l' => $l])</div>@empty<p class="mt-1 text-sm text-gray-600">{{ __('coaching_batches.none.day') }}</p>@endforelse</section>@endforeach</div>

        <div class="hidden sm:block">
            <div class="mb-3 flex gap-4 text-sm">@foreach (['day', 'room'] as $k)<a href="{{ route('panel.coaching_batches.week', ['from' => $first] + ($k === 'room' ? ['by' => 'room'] : [])) }}" @if ($by === $k) aria-current="page" @endif @class(['underline text-gray-600' => $by !== $k, 'font-semibold' => $by === $k])>{{ __('coaching_batches.tabs.'.$k) }}</a>@endforeach</div>
            <div class="card overflow-x-auto !p-0"><table class="table text-sm"><thead><tr>@if ($by === 'room')<th>{{ __('coaching_batches.columns.room') }}</th>@endif @foreach ($days as $d => $list)<th @class(['text-emerald-800' => $d === $today])>{{ __('coaching_batches.weekdays.'.Lessons::weekday($d)) }}<span class="block font-normal">{{ $date($d) }}</span></th>@endforeach</tr></thead>
                <tbody>
                    @if ($by === 'room')
                        @foreach ($rooms as $room)<tr class="align-top"><th scope="row" class="whitespace-nowrap">{{ $room === '' ? __('coaching_batches.room_none') : $room }}</th>@foreach ($days as $list)<td class="space-y-3">@foreach ($list->filter(fn ($l) => (string) Lessons::roomText($l->room) === $room) as $l)@include('edu_batches::partials.lesson', ['l' => $l])@endforeach</td>@endforeach</tr>@endforeach
                    @else
                        <tr class="align-top">@foreach ($days as $list)<td class="space-y-3">@foreach ($list as $l)@include('edu_batches::partials.lesson', ['l' => $l])@endforeach</td>@endforeach</tr>
                    @endif
                </tbody></table></div>
        </div>
    @endif
</x-layouts.panel>
