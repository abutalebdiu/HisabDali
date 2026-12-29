{{-- M74.03 On the page of a student (EduStudents): his last month; only for who may see the attendance. Needs $student (EduStudent). Added by hand (batch 44). --}}
@php use App\Modules\EduDays\Support\Attendance; use App\Support\Access\Access; use App\Support\Display; use Carbon\CarbonImmutable; $seen = Access::allows('education.coaching.presence.view') ? Attendance::of($student) : null; @endphp
@if ($seen !== null)
<section class="card text-sm"><h2 class="font-semibold">{{ __('edu_days.of_student.title') }}</h2>
    @if ($seen['all'] === 0)<p class="mt-1 text-gray-600">{{ __('edu_days.of_student.none') }}</p>
    @else<p class="mt-1">{{ __('edu_days.of_student.line', ['all' => Display::number($seen['all']), 'came' => Display::number($seen['came'])]) }}@if ($seen['late'] > 0), {{ __('edu_days.of_student.late', ['n' => Display::number($seen['late'])]) }}@endif</p>
        @if ($seen['days'] !== [])<ul class="mt-1 divide-y divide-gray-100">@foreach ($seen['days'] as $r)<li class="flex justify-between gap-3 py-1.5"><span>{{ Display::date(CarbonImmutable::parse($r['day'])) }}, {{ $r['batch'] }}</span><span class="text-gray-600">{{ __('edu_days.states.'.$r['state']) }}</span></li>@endforeach</ul>@endif
    @endif
</section>
@endif
