{{-- M73.03 On the page of a student: the last SMS to his guardian that were about him; no text, no sum. Needs $student (EduStudent). Added by hand (batch 43). --}}
@php use App\Modules\EduMessages\Support\GuardianSms; use App\Modules\EduStudents\Support\Houses; use App\Support\Access\Access; use App\Support\Display; $smsRows = Access::allows(Houses::key($student->house, 'fee.view')) ? GuardianSms::lastOf($student) : null; @endphp
@if ($smsRows !== null)
<section class="card text-sm"><h2 class="font-semibold">{{ __('edu_messages.student.title') }}</h2>
    @if ($smsRows->isEmpty())<p class="mt-1 text-gray-600">{{ __('edu_messages.student.none') }}</p>
    @else<ul class="mt-1 divide-y divide-gray-100">@foreach ($smsRows as $m)<li class="flex justify-between gap-3 py-2"><span>{{ Display::date($m->day) }}, {{ __('edu_messages.went.'.$m->kind) }}</span><span class="text-gray-600">{{ __('edu_messages.states.'.$m->state) }}</span></li>@endforeach</ul>@endif
</section>
@endif
