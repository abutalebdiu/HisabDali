{{-- M42.02 Times across, staff down; from a wide screen on, phones have the list. Needs $grid (DayBoard::grid), $isToday. Added by hand (batch 26). --}}
@php
    use App\Modules\Appointments\Support\VisitWords;
    $colours = ['planned' => 'border-sky-400 bg-sky-100 text-sky-900', 'waiting' => 'border-amber-400 bg-amber-100 text-amber-900', 'active' => 'border-violet-400 bg-violet-100 text-violet-900', 'completed' => 'border-emerald-300 bg-emerald-50 text-emerald-900'];
@endphp
<section class="card mb-4 hidden overflow-x-auto lg:block" aria-label="{{ __('appointments.day.grid') }}">
    <div class="flex text-xs text-gray-600">
        <span class="w-32 shrink-0"></span>
        <div class="relative h-5 grow">@foreach ($grid['hours'] as $hour)<span class="absolute" style="left:{{ $hour['left'] }}%">{{ VisitWords::time($hour['at']) }}</span>@endforeach</div>
    </div>
    @foreach ($grid['rows'] as $line)
        <div class="flex items-stretch border-t border-gray-100">
            <span class="flex w-32 shrink-0 items-center gap-2 py-1 pr-2 text-sm font-medium">
                <span class="inline-block h-3 w-3 shrink-0 rounded-full" style="background:{{ preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $line['staff']?->colour) ? $line['staff']->colour : '#9ca3af' }}" aria-hidden="true"></span>
                <span>{{ $line['staff']?->name ?? __('appointments.nobody') }}@if ($line['off'])<span class="block text-xs font-normal text-gray-500">{{ __('appointments.day.'.($isToday ? 'off' : 'off_day')) }}</span>@endif</span>
            </span>
            <div class="relative h-14 grow bg-gray-100">
                @foreach ($line['work'] as $span)<span class="absolute inset-y-0 bg-white" style="left:{{ $span['left'] }}%;width:{{ $span['width'] }}%"></span>@endforeach
                @foreach ($grid['hours'] as $hour)<span class="absolute inset-y-0 border-l border-gray-100" style="left:{{ $hour['left'] }}%"></span>@endforeach
                @foreach ($line['blocks'] as $block)
                    <a href="{{ route('panel.appointments.show', $block['visit']) }}" class="absolute overflow-hidden rounded border px-1 text-xs {{ $colours[$block['visit']->state] ?? $colours['planned'] }}" style="top:3px;bottom:3px;left:{{ $block['left'] }}%;width:{{ $block['width'] }}%" title="{{ VisitWords::time($block['from']) }}–{{ VisitWords::time($block['to']) }} {{ $block['visit']->name() }}: {{ $block['text'] }}"><span class="block truncate font-medium">{{ $block['visit']->name() }}</span><span class="block truncate">{{ $block['text'] }}</span></a>
                @endforeach
                @if ($grid['now'] !== null)<span class="absolute inset-y-0 border-l-2 border-rose-500" style="left:{{ $grid['now'] }}%" aria-hidden="true"></span>@endif
            </div>
        </div>
    @endforeach
</section>
