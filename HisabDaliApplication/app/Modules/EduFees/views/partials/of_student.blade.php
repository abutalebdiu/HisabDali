{{-- M73.02, M74.02 What a student owes, for his page (EduStudents). Needs $student, $house. No sum without fee.view. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\EduStudents\Support\Houses; $feeKey = Houses::key($house, 'fee.view'); $w = fn (string $k, array $v = []) => Houses::say($house, $k, $v); @endphp
@allowed($feeKey)
@php
    $feeState = \App\Modules\EduFees\Support\Charges::state(\App\Models\Business::query()->findOrFail($student->business_id), $house, [(string) $student->getKey()])[(string) $student->getKey()];
    $feeRows = array_slice(array_values(array_filter($feeState['rows'], fn (array $r) => $r['owed'] > 0)), 0, 6);
@endphp
<section class="card text-sm"><h2 class="mb-1 text-base font-semibold">{{ $w('edu_fees.of_student') }}</h2>
    <p @class(['text-lg font-semibold tabular-nums', 'text-amber-800' => $feeState['late'] > 0])>{{ $feeState['owed'] > 0 ? $w('edu_fees.owes', ['sum' => SheetList::sum($feeState['owed'])]) : $w('edu_fees.owes_nothing') }}</p>
    @if ($feeRows !== [])<ul class="divide-y divide-gray-100">@foreach ($feeRows as $r)<li class="flex justify-between gap-3 py-1.5"><span>{{ $r['label'] }}</span><span class="tabular-nums">{{ SheetList::sum($r['owed']) }}</span></li>@endforeach</ul>@endif
    <p class="mt-2 flex flex-wrap gap-2">@allowed(Houses::key($house, 'fee.take'))<a href="{{ Houses::route($house, 'fees.take', $student->party_id) }}" class="btn-primary">{{ $w('edu_fees.buttons.take') }}</a>@endallowed<a href="{{ Houses::route($house, 'fees.student', $student) }}" class="btn-secondary">{{ $w('edu_fees.student.link') }}</a></p></section>
@endallowed
