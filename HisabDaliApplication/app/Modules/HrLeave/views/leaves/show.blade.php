{{-- M79.03 One leave: what was asked, what is left, who else is away, and the decision (/panel/hr_leave/{id}). Needs $leave, $own, $plan, $year, $warnings, $needsPaper, $balance, $others. Added by hand (batch 19). --}}
@php
    use App\Modules\HrLeave\Support\LeaveBook; use App\Support\Access\Access; use App\Support\Display; use Illuminate\Support\Carbon;
    $may = Access::allows('hr.leave.manage');
@endphp
<x-layouts.panel :title="$leave->employee->displayName().' · '.$leave->kind->name">
    <a href="{{ route('panel.hr_leave.index', ['state' => $leave->state]) }}" class="btn-link !px-0">← {{ __('hr_leave.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ $leave->employee->displayName() }}</h1>@include('hr_leave::partials.state')
    </div>
    @foreach (['leave', 'from', 'note', 'paper_seen'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-500">{{ __('hr_leave.fields.number') }}</dt><dd>{{ Display::digits($leave->number) }}</dd>
                    <dt class="text-gray-500">{{ __('hr_leave.fields.kind_id') }}</dt><dd>{{ $leave->kind->name }} ({{ __('hr_leave.show.'.($leave->kind->paid ? 'paid' : 'unpaid')) }})</dd>
                    <dt class="text-gray-500">{{ __('hr_leave.fields.days') }}</dt><dd>@include('hr_leave::partials.dates')</dd>
                    <dt class="text-gray-500">{{ __('hr_leave.fields.reason') }}</dt><dd class="whitespace-pre-line">{{ $leave->reason ?: '—' }}</dd>
                    <dt class="text-gray-500">{{ __('hr_leave.fields.paper') }}</dt><dd>@if ($leave->paper_path)<a href="{{ route('panel.hr_leave.paper', $leave) }}" target="_blank" rel="noopener" class="btn-link !px-0">{{ __('hr_leave.show.paper') }}</a>@else{{ __('hr_leave.show.no_paper') }}@endif</dd>
                    <dt class="text-gray-500">{{ __('hr_leave.fields.asked_by') }}</dt><dd>{{ $leave->asker?->name ?? '—' }}@if ($leave->by_self), {{ __('hr_leave.show.by_self') }}@endif · {{ Display::date($leave->created_at->timezone('Asia/Dhaka')) }}</dd>
                    @if ($leave->decided_at)<dt class="text-gray-500">{{ __('hr_leave.fields.decided_by') }}</dt><dd>{{ $leave->decider?->name ?? '—' }} · {{ Display::date($leave->decided_at->timezone('Asia/Dhaka')) }}</dd>@endif
                    @if ($leave->decision_note)<dt class="text-gray-500">{{ __('hr_leave.show.note') }}</dt><dd>{{ $leave->decision_note }}</dd>@endif
                    @if ($leave->cancelled_at)<dt class="text-gray-500">{{ $leave->stateLabel() }}</dt><dd>{{ __('hr_leave.show.cancelled', ['name' => $leave->canceller?->name ?? '—', 'day' => Display::date($leave->cancelled_at->timezone('Asia/Dhaka'))]) }}@if ($leave->cancel_reason): {{ $leave->cancel_reason }}@endif</dd>@endif
                </dl>
            </section>

            @if ($leave->isAsked())
                <section class="card" aria-labelledby="decide-title">
                    <h2 id="decide-title" class="font-semibold">{{ __('hr_leave.show.decide') }}</h2>
                    @if ($warnings !== [] || $needsPaper)
                        <div class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p class="font-medium">{{ __('hr_leave.show.look') }}</p>
                            <ul class="ml-5 list-disc">@foreach ($warnings as [$reason, $values])<li>{{ __('hr_leave.errors.'.$reason, $values) }}</li>@endforeach @if ($needsPaper)<li>{{ __('hr_leave.show.no_paper') }}</li>@endif</ul></div>
                    @endif
                    @if ($own)<p class="mt-2 text-sm text-gray-600">{{ __('hr_leave.show.own') }}</p>
                    @elseif ($may)
                        <form method="POST" action="{{ route('panel.hr_leave.approve', $leave) }}" class="mt-3 space-y-2" novalidate>@csrf
                            @if ($needsPaper)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="paper_seen" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('hr_leave.fields.paper_seen') }}</label>@endif
                            <x-form.text name="note" id="approve_note" :label="__('hr_leave.show.note')" maxlength="200" />
                            <button type="submit" class="btn-primary">{{ __('hr_leave.show.approve') }}</button>
                        </form>
                        <form method="POST" action="{{ route('panel.hr_leave.refuse', $leave) }}" class="mt-4 flex flex-wrap items-end gap-2 border-t border-gray-100 pt-4" novalidate>@csrf
                            <div class="min-w-[14rem] flex-1"><x-form.text name="note" id="refuse_note" :label="__('hr_leave.show.refuse_note')" maxlength="200" required /></div>
                            <button type="submit" class="btn-secondary">{{ __('hr_leave.show.refuse') }}</button>
                        </form>
                    @endif
                </section>
            @elseif ($leave->isApproved())
                <section class="card" aria-labelledby="back-title">
                    <h2 id="back-title" class="font-semibold">{{ __('hr_leave.show.cancel') }}</h2>
                    <p class="help">{{ __('hr_leave.help.came_back') }}</p>
                    @if ($own)<p class="mt-2 text-sm text-gray-600">{{ __('hr_leave.show.own') }}</p>
                    @elseif ($may)
                        <form method="POST" action="{{ route('panel.hr_leave.cancel', $leave) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf
                            <div class="min-w-[14rem] flex-1"><x-form.text name="note" id="cancel_note" :label="__('hr_leave.show.cancel_note')" maxlength="200" required :help="__('hr_leave.show.cancel_help')" /></div>
                            <button type="submit" class="btn-secondary">{{ __('hr_leave.show.cancel') }}</button>
                        </form>
                    @endif
                </section>
            @endif
        </div>

        <aside class="space-y-4">
            <section class="card" aria-labelledby="left-title">
                <h2 id="left-title" class="mb-2 font-semibold">{{ __('hr_leave.show.balance', ['year' => Display::number($year), 'kind' => $leave->kind->name]) }}</h2>
                <dl class="grid grid-cols-2 gap-2 text-sm">
                    @foreach (['given', 'carried', 'adjusted', 'used', 'waiting', 'left'] as $key)
                        @if ($balance[$key] !== 0 || in_array($key, ['given', 'used', 'left'], true))<dt class="text-gray-500">{{ __('hr_leave.balance.'.$key) }}</dt><dd class="text-right font-medium">{{ $balance[$key] === null ? __('hr_leave.balance.no_limit') : LeaveBook::show($balance[$key]) }}</dd>@endif
                    @endforeach
                </dl>
                <a href="{{ route('panel.hr_leave.balances.person', $leave->employee) }}" class="btn-link !px-0">{{ __('hr_leave.balance.title') }}</a>
            </section>
            <section class="card" aria-labelledby="days-title">
                <h2 id="days-title" class="mb-2 font-semibold">{{ __('hr_leave.show.days') }}</h2>
                @php $shown = $leave->isAsked() ? $plan : $leave->days->where('live', true)->mapWithKeys(fn ($d) => [$d->day->toDateString() => $d->halves])->all(); @endphp
                <p class="text-sm text-gray-700">@forelse ($shown as $day => $halves)<span class="mr-2 inline-block whitespace-nowrap">{{ Display::date(Carbon::parse($day)) }}@if ($halves === 1) (½)@endif</span>@empty — @endforelse</p>
                @unless ($leave->kind->count_off)<p class="help">{{ __('hr_leave.show.off_out') }}</p>@endunless
            </section>
            @if ($others->isNotEmpty())
                <section class="card text-sm" aria-labelledby="others-title"><h2 id="others-title" class="mb-2 font-semibold">{{ __('hr_leave.show.others') }}</h2>
                    <ul class="space-y-1">@foreach ($others as $other)<li>{{ $other->employee->displayName() }}: {{ Display::date($other->from_day) }} – {{ Display::date($other->to_day) }}</li>@endforeach</ul></section>
            @endif
        </aside>
    </div>
</x-layouts.panel>
