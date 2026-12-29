{{-- M73.01, M74.02 Somebody leaves; what is still owed is shown before, and why comes out of a short list. Needs $student, $owed (null = may not see), $months, $today. Added by hand (batch 43). --}}
@php use App\Modules\EduStudents\Models\EduStudent; use App\Modules\EduStudents\Support\EduSettings; use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="$w('edu_students.steps.leave')">
    @include('edu_students::partials.head', ['title' => $w('edu_students.steps.leave')])
    @if ($owed)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-amber-900">{{ $w('edu_students.leave.owed', ['sum' => Money::show($owed)]) }}</p>@endif
    <form method="POST" action="{{ $to('leave.save', $student) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <x-form.date name="day" :label="$w('edu_students.fields.day')" :value="$today" required />
        <x-form.select name="why" :label="$w('edu_students.fields.why')" :options="$w('edu_students.why')" required />
        <ul class="list-disc space-y-1 pl-5 text-sm text-gray-600"><li>{{ $w('edu_students.leave.fees') }}</li><li>{{ $w('edu_students.leave.name', ['n' => EduSettings::num($months)]) }}</li></ul>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ $w('edu_students.steps.leave') }}</button><a href="{{ $to('show', $student) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
