{{-- M75.01 On the page of a student: where and when he learns. Needs $student (EduStudent). Added by hand (batch 44). --}}
@php use App\Modules\EduBatches\Support\Lessons; use App\Modules\EduTutor\Support\Tuitions; use App\Support\Access\CurrentBusiness; $learns = $student->current->isEmpty() ? collect() : Tuitions::query(CurrentBusiness::get())->whereIn('group_id', $student->current->pluck('group_id'))->get(); @endphp
@if ($learns->isNotEmpty())
    <section class="card"><h2 class="font-semibold">{{ __('tutor_tuitions.parts.days') }}</h2>@foreach ($learns as $p)<p class="mt-1"><a href="{{ route('panel.tutor_tuitions.show', $p) }}" class="btn-link !px-0">{{ $p->name() }}</a>@foreach (Lessons::of($p) as $t)<span class="block text-sm text-gray-600">{{ Lessons::text($t) }}</span>@endforeach</p>@endforeach</section>
@endif
