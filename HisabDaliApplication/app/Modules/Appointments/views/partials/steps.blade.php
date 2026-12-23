{{-- M42.02 What can be done with a visit now, one press each. Needs $visit, $grace, $to (day or show); $staff (Staff::active) on its own page to pick who begins. Added by hand (batch 26). --}}
@php
    use App\Modules\Appointments\Models\Appointment; use App\Modules\Appointments\Support\Visits; use App\Modules\Appointments\Support\VisitWords; use App\Support\Access\Access;
    $may = Access::allows('service.salon.appointment.manage');
    $isToday = $visit->dayText() === VisitWords::today(); $past = $visit->dayText() < VisitWords::today();
    $began = $visit->starts_at->isPast();
    $main = match (true) {
        ! $may => [],
        $visit->state === Appointment::PLANNED && $isToday => ['came', 'start'],
        $visit->state === Appointment::WAITING && $isToday => ['start'],
        $visit->isOpen() && ($isToday || $past) => ['done'],
        default => [],
    };
    $other = $may && $visit->state === Appointment::PLANNED && $began ? ['no_show'] : [];
    $canBill = in_array($visit->state, [Appointment::ACTIVE, Appointment::COMPLETED], true) && ! $visit->isBilled() && $visit->no_bill === null && Access::allows('service.salon.bill.create') && Route::has('panel.salon_bills.create');
    $url = fn (string $step) => route('panel.appointments.step', [$visit, $step]);
@endphp
@if ($main !== [] || $other !== [] || $canBill)
    <div class="flex flex-wrap items-center gap-2 print:hidden">
        @foreach ($main as $i => $step)
            <form method="POST" action="{{ $url($step) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="{{ $i === 0 ? 'btn-primary' : 'btn-secondary' }}">{{ __('appointments.steps.'.$step) }}<span class="sr-only">: {{ $visit->name() }}</span></button></form>
        @endforeach
        @if ($canBill)<a href="{{ route('panel.salon_bills.create', ['visit' => $visit->getKey()]) }}" class="{{ $visit->state === Appointment::COMPLETED ? 'btn-primary' : 'btn-secondary' }}">{{ __('appointments.steps.bill') }}<span class="sr-only">: {{ $visit->name() }}</span></a>@endif
        @foreach ($other as $step)
            <form method="POST" action="{{ $url($step) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="btn-secondary">{{ __('appointments.steps.'.$step) }}<span class="sr-only">: {{ $visit->name() }}</span></button></form>
        @endforeach
    </div>
@endif
