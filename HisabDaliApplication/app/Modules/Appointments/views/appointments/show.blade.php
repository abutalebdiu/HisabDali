{{-- M42.02 One visit. Needs $visit, $grace, $turn, $staff, $more. Added by hand (batch 26). --}}
@php
    use App\Modules\Appointments\Models\Appointment; use App\Modules\Appointments\Support\Visits; use App\Modules\Appointments\Support\VisitWords; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('service.salon.appointment.manage'); $back = Visits::backTo($visit);
    $prices = $visit->lines->pluck('price_paisa'); $isToday = $visit->dayText() === VisitWords::today();
    $times = array_filter(['booked' => $visit->booked_at, 'came' => $visit->came_at, 'began' => $visit->began_at, 'done' => $visit->done_at]);
@endphp
<x-layouts.panel :title="$visit->name()">
    <a href="{{ route('panel.appointments.index', $isToday ? [] : ['day' => $visit->dayText()]) }}" class="btn-link !px-0">← {{ __('appointments.back_to_day') }}</a>
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold sm:text-2xl">{{ $visit->name() }}</h1>
            <p class="text-gray-700">{{ VisitWords::day($visit->dayText()) }}, {{ VisitWords::time($visit->starts_at) }} – {{ VisitWords::time($visit->ends_at) }}@if ($visit->serial !== null) · {{ __('appointments.serial') }} {{ Display::number($visit->serial) }}@endif</p>
            <p class="text-sm text-gray-600">{{ __('appointments.kinds.'.$visit->kind) }} · {{ Display::digits($visit->code()) }}</p>
        </div>
        @include('appointments::partials.state')
    </div>
    @foreach (['visit', 'by', 'staff', 'time', 'why'] as $field)@error($field)<div class="alert-error mb-4" role="alert">{{ $message }}</div>@enderror @endforeach
    @if ($visit->state === 'waiting')<p class="mb-4 text-amber-900">@if ($turn){{ __('appointments.wait.turn', ['wait' => VisitWords::wait($turn['from']), 'time' => VisitWords::time($turn['from'])]) }}@if ($turn['over']) · {{ __('appointments.wait.over') }}@endif @else{{ __('appointments.wait.unknown') }}@endif</p>@endif

    <div class="max-w-3xl space-y-4">
        <div>@include('appointments::partials.steps', ['to' => 'show'])</div>

        <section class="card !p-0" aria-label="{{ __('appointments.fields.lines') }}">
            <ul class="divide-y divide-gray-100">
                @foreach ($visit->lines as $line)
                    <li class="flex items-start justify-between gap-3 px-4 py-3">
                        <span><span class="block font-medium">{{ $line->service?->label() }}</span><span class="block text-sm text-gray-700">{{ VisitWords::time($line->starts_at) }} – {{ VisitWords::time($line->ends_at) }} · {{ $line->staff?->name ?? __('appointments.nobody') }}@if ($line->any_staff) ({{ __('appointments.anybody') }})@endif</span></span>
                        <span class="shrink-0 text-sm">{{ $line->price_paisa === null ? __('appointments.show.no_price') : Money::show($line->price_paisa) }}</span>
                    </li>
                @endforeach
                <li class="px-4 py-3 text-sm"><span class="flex justify-between gap-3 font-semibold"><span>{{ __('appointments.show.total') }}</span><span>{{ $prices->contains(null) && $prices->filter()->isEmpty() ? __('appointments.show.no_price') : Money::show((int) $prices->sum()) }}</span></span><span class="text-gray-600">{{ __('appointments.show.price_help') }}</span></li>
            </ul>
        </section>

        @if ($visit->isBilled())
            <p class="card text-sm">{{ __('appointments.show.billed') }}@if (Access::allows('service.salon.bill.view') && Route::has('panel.salon_bills.show')) · <a href="{{ route('panel.salon_bills.show', $visit->salon_bill_id) }}" class="btn-link">{{ __('appointments.show.open_bill') }}</a>@endif</p>
        @elseif ($visit->no_bill !== null)
            <div class="card flex flex-wrap items-center justify-between gap-2 text-sm"><p>{{ __('appointments.show.no_bill', ['why' => $visit->no_bill]) }}</p>@if ($may)<form method="POST" action="{{ route('panel.appointments.step', [$visit, 'no_bill']) }}">@csrf<input type="hidden" name="to" value="show"><button type="submit" class="btn-secondary">{{ __('appointments.steps.bill_after_all') }}</button></form>@endif</div>
        @endif

        <section class="card text-sm">
            <dl class="grid grid-cols-2 gap-2 sm:grid-cols-4">@foreach ($times as $key => $time)<div><dt class="text-gray-600">{{ __('appointments.show.'.$key) }}</dt><dd class="font-medium">{{ VisitWords::time($time) }}</dd></div>@endforeach</dl>
            @if ($visit->mobile)<p class="mt-2"><a href="tel:{{ $visit->mobile }}" class="btn-link !px-0">{{ Display::digits($visit->mobile) }}</a>@if ($visit->party_id && Access::allows('core.party.party.view') && Route::has('panel.parties.show')) · <a href="{{ route('panel.parties.show', $visit->party_id) }}" class="btn-link">{{ __('appointments.show.customer') }}</a>@endif</p>@endif
            @if ($visit->note)<p class="mt-2">{{ __('appointments.fields.note') }}: {{ $visit->note }}</p>@endif
            @if ($visit->cancelled_by)<p class="mt-2">{{ __('appointments.fields.by') }}: {{ __('appointments.cancelled_by.'.$visit->cancelled_by) }}</p>@endif
            @if ($visit->creator)<p class="mt-2 text-gray-600">{{ __('appointments.show.by', ['name' => $visit->creator->name]) }}</p>@endif
        </section>

        @if ($more->isNotEmpty())
            <section class="card text-sm"><h2 class="font-semibold">{{ __('appointments.show.more') }}</h2><ul class="mt-1 space-y-1">@foreach ($more as $one)<li><a href="{{ route('panel.appointments.show', $one) }}" class="btn-link !px-0">{{ VisitWords::day($one->dayText()) }}, {{ VisitWords::time($one->starts_at) }}</a> · {{ VisitWords::state($one->state) }}</li>@endforeach</ul></section>
        @endif

        @if ($may)
            <div class="flex flex-wrap items-start gap-3">
                @if ($visit->isOpen())<a href="{{ route('panel.appointments.edit', $visit) }}" class="btn-secondary">{{ __('appointments.steps.change') }}</a>@endif
                <a href="{{ route('panel.appointments.create', ['again' => $visit->getKey()]) }}" class="btn-secondary">{{ __('appointments.steps.again') }}</a>
                @if ($back !== null)<form method="POST" action="{{ route('panel.appointments.step', [$visit, 'back']) }}">@csrf<input type="hidden" name="to" value="show"><button type="submit" class="btn-secondary">{{ __('appointments.steps.back') }}</button></form>@endif
            </div>
            @if ($isToday && in_array($visit->state, [Appointment::PLANNED, Appointment::WAITING], true))
                <details class="card"><summary class="cursor-pointer font-semibold">{{ __('appointments.with') }}</summary>
                    <form method="POST" action="{{ route('panel.appointments.step', [$visit, 'start']) }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="to" value="show">
                        @foreach ($visit->lines as $i => $line)
                            @php $now = $turn['staff'][$i] ?? $line->staff_id; @endphp
                            <div><label for="s_{{ $i }}" class="label">{{ $line->service?->label() }}</label><select id="s_{{ $i }}" name="staff[{{ $line->getKey() }}]" class="input sm:max-w-xs">@foreach ($staff as $person)<option value="{{ $person->getKey() }}" @selected((string) $now === (string) $person->getKey())>{{ $person->name }}</option>@endforeach</select></div>
                        @endforeach
                        <button type="submit" class="btn-primary">{{ __('appointments.steps.start') }}</button>
                    </form>
                </details>
            @endif
            @if (in_array($visit->state, [Appointment::PLANNED, Appointment::WAITING], true))
                <details class="card"><summary class="cursor-pointer font-semibold">{{ __('appointments.steps.cancel') }}</summary>
                    <p class="mt-1 text-sm">{{ __('appointments.cancel_ask') }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">@foreach (Appointment::CANCELLED_BY as $by)<form method="POST" action="{{ route('panel.appointments.step', [$visit, 'cancel']) }}">@csrf<input type="hidden" name="to" value="show"><input type="hidden" name="by" value="{{ $by }}"><button type="submit" class="btn-secondary">{{ __('appointments.cancelled_by.'.$by) }}</button></form>@endforeach</div>
                </details>
            @endif
            @if ($visit->state === Appointment::COMPLETED && ! $visit->isBilled() && $visit->no_bill === null)
                <details class="card"><summary class="cursor-pointer font-semibold">{{ __('appointments.steps.no_bill') }}</summary>
                    <form method="POST" action="{{ route('panel.appointments.step', [$visit, 'no_bill']) }}" class="mt-2 space-y-2">@csrf<input type="hidden" name="to" value="show"><x-form.text name="why" :label="__('appointments.show.no_bill_why')" :help="__('appointments.show.no_bill_example')" maxlength="120" required /><button type="submit" class="btn-secondary">{{ __('appointments.steps.no_bill') }}</button></form>
                </details>
            @endif
        @endif
    </div>
</x-layouts.panel>
