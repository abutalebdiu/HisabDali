{{--
    M06.04 Crop cycle detail, planned vs actual (FR-M06.04-12, -13,
    BR-M06.04-06/-07): each due crop task with its result (on time within
    the setting's days, early, late, missed, skipped, still due) and the
    work done without a plan. Computed when read. Written by hand.
--}}
@php
    use App\Support\Display;
    use Carbon\CarbonImmutable;
    $toneFor = ['on_time' => 'bg-emerald-100 text-emerald-800', 'early' => 'bg-sky-100 text-sky-800', 'late' => 'bg-amber-100 text-amber-800', 'missed' => 'bg-red-100 text-red-800', 'skipped' => 'bg-gray-100 text-gray-700', 'due' => 'bg-gray-100 text-gray-700'];
@endphp

@if (! $plan['has_plan'])
    <p class="card text-gray-600 text-sm">{{ __('crop_cycles.calendar.no_plan') }}</p>
@else
    @if ($plan['counted'] + $plan['unplanned'] > 0)
        <p class="card !p-3 mb-3 text-sm">{{ __('crop_cycles.calendar.summary', [
            'on_time' => Display::number($plan['on_time']), 'counted' => Display::number($plan['counted']),
            'off_time' => Display::number($plan['off_time']), 'missed' => Display::number($plan['missed']),
            'unplanned' => Display::number($plan['unplanned']),
        ]) }}</p>
    @endif

    @if ($plan['rows'] === [])
        <p class="card text-gray-600 text-sm">{{ __('crop_cycles.calendar.empty') }}</p>
    @else
        <div class="card !p-0 overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="text-left text-gray-500 border-b border-gray-100">
                    <tr>
                        <th class="px-4 py-2.5 font-normal">{{ __('crop_cycles.summary.planned') }}</th>
                        <th class="px-4 py-2.5 font-normal">{{ __('schedules.fields.title') }}</th>
                        <th class="px-4 py-2.5 font-normal">{{ __('crop_cycles.summary.actual') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($plan['rows'] as $row)
                        <tr class="border-b border-gray-50">
                            <td class="px-4 py-2 whitespace-nowrap">{{ Display::date(CarbonImmutable::parse($row['due_on'])) }}</td>
                            <td class="px-4 py-2">{{ $row['schedule']?->title }}</td>
                            <td class="px-4 py-2">
                                <span class="rounded-full px-2 py-0.5 text-xs {{ $toneFor[$row['class']] }}">{{ __('crop_cycles.calendar.classes.'.$row['class'], ['n' => Display::number($row['days'] ?? 0)]) }}</span>
                                @if ($row['occurrence']->activity)
                                    <a href="{{ route('panel.activities.show', $row['occurrence']->activity) }}" class="btn-link text-xs ml-1">{{ Display::date($row['occurrence']->activity->done_on) }}</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endif

@if ($plan['unplanned_rows']->isNotEmpty())
    <section class="mt-4">
        <h2 class="font-semibold mb-2">{{ __('crop_cycles.calendar.unplanned') }}</h2>
        <ul class="card !p-3 text-sm space-y-1">
            @foreach ($plan['unplanned_rows'] as $activity)
                <li><a href="{{ route('panel.activities.show', $activity) }}" class="hover:underline">{{ Display::date($activity->done_on) }} · {{ __('activities.types.'.$activity->activity_type) }}</a></li>
            @endforeach
        </ul>
    </section>
@endif
