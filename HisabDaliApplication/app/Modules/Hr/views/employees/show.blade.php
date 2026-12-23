{{--
    M79.01 One employee (/panel/employees/{id}). The NID is masked; the whole
    number shows for one view after hr.employee.nid and a reason.
    Needs $employee, $revealed, $month, $figures, $shift, $worker.
    Added by hand (batch 18).
--}}
@php
    use App\Support\Access\Access; use App\Support\Display;
    $local = fn (?string $m) => $m && str_starts_with($m, '+88') ? substr($m, 3) : $m;
    $today = now('Asia/Dhaka')->toDateString();
    $moves = ['working' => ['leave', 'left'], 'on_leave' => ['back', 'left'], 'left' => ['again']][$employee->state];
@endphp
<x-layouts.panel :title="$employee->displayName()">
    <a href="{{ route('panel.employees.index') }}" class="btn-link !px-0">← {{ __('hr.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            @if ($employee->photo_path)
                <img src="{{ route('panel.employees.photo', $employee) }}" alt="{{ $employee->displayName() }}" class="h-16 w-16 rounded-xl object-cover">
            @endif
            <div>
                <h1 class="text-xl font-semibold sm:text-2xl">{{ $employee->displayName() }}</h1>
                <p class="text-sm text-gray-600">{{ Display::digits($employee->number) }} · {{ $employee->stateLabel() }}@if ($employee->post) · {{ $employee->post->name }}@endif</p>
            </div>
        </div>
        <div class="flex flex-wrap gap-2">
            @allowed('hr.attendance.view')<a href="{{ route('panel.hr_attendance.person', $employee) }}" class="btn-secondary">{{ __('hr_attendance.title') }}</a>@endallowed
            {{-- Batch 19 (M79.04). --}}@allowed('hr.salary.view')<a href="{{ route('panel.salaries.show', $employee) }}" class="btn-secondary">{{ __('payroll.nav.salaries') }}</a>@endallowed
            {{-- Batch 19 (M79.03, M79.09). --}}@allowed('hr.leave.view')<a href="{{ route('panel.hr_leave.balances.person', $employee) }}" class="btn-secondary">{{ __('hr.nav.leave') }}</a>@endallowed
            @allowed('hr.salary.view')<a href="{{ route('panel.staff_book.show', $employee) }}" class="btn-secondary">{{ __('hr.nav.staff_book') }}</a>@endallowed
            {{-- Batch 26 (M79.11). --}}@allowed('hr.leaving.manage')<a href="{{ route('panel.staff_leaving.create', ['employee' => $employee->id]) }}" class="btn-secondary">{{ __('hr.nav.staff_leaving') }}</a>@endallowed
            @allowed('hr.employee.manage')<a href="{{ route('panel.employees.edit', $employee) }}" class="btn-primary">{{ __('ui.edit') }}</a>@endallowed
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card" aria-labelledby="facts-title">
                <h2 id="facts-title" class="mb-3 font-semibold">{{ __('hr.parts.job') }}</h2>
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-500">{{ __('hr.fields.mobile') }}</dt><dd>@if ($employee->party?->mobile)<a href="tel:{{ $employee->party->mobile }}" class="btn-link !px-0">{{ Display::digits($local($employee->party->mobile)) }}</a>@else — @endif</dd>
                    <dt class="text-gray-500">{{ __('hr.fields.section_id') }}</dt><dd>{{ $employee->section?->name ?? '—' }}</dd>
                    <dt class="text-gray-500">{{ __('hr.fields.joined_on') }}</dt><dd>{{ Display::date($employee->joined_on) }}</dd>
                    <dt class="text-gray-500">{{ __('hr.fields.pay_kind') }}</dt><dd>{{ __('hr.pay_kinds.'.$employee->pay_kind) }}</dd>
                    <dt class="text-gray-500">{{ __('hr.fields.shift_id') }}</dt><dd>{{ $shift?->optionLabel() ?? __('hr.no_shift') }}</dd>
                    <dt class="text-gray-500">{{ __('hr.fields.membership_id') }}</dt><dd>{{ $employee->membership ? $employee->membership->name.' ('.$employee->membership->role?->optionLabel().')' : __('hr.no_login') }}</dd>
                    @if ($employee->isLeft())<dt class="text-gray-500">{{ __('hr.states.left') }}</dt><dd>{{ Display::date($employee->left_on) }}: {{ $employee->left_reason }}</dd>@endif
                    @if ($employee->note)<dt class="text-gray-500">{{ __('hr.fields.note') }}</dt><dd class="whitespace-pre-line">{{ $employee->note }}</dd>@endif
                </dl>
                @if ($employee->isLeft() && $employee->membership?->status === 'active')
                    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('hr.login_open') }} @allowed('core.business.member.view')<a href="{{ route('panel.staff.show', $employee->membership) }}" class="underline">{{ $employee->membership->name }}</a>@endallowed</p>
                @endif
            </section>

            <section class="card" aria-labelledby="private-title">
                <h2 id="private-title" class="mb-3 font-semibold">{{ __('hr.parts.private') }}</h2>
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[12rem_1fr]">
                    <dt class="text-gray-500">{{ __('hr.emergency') }}</dt><dd>@if ($employee->emergency_name){{ $employee->emergency_name }}@if ($employee->emergency_relation) ({{ $employee->emergency_relation }})@endif @if ($employee->emergency_mobile)<a href="tel:{{ $employee->emergency_mobile }}" class="btn-link">{{ Display::digits($local($employee->emergency_mobile)) }}</a>@endif @else — @endif</dd>
                    <dt class="text-gray-500">{{ __('hr.fields.nid') }}</dt><dd>{{ $employee->nid_last4 ? Display::digits($revealed ? (string) $employee->nid : (string) $employee->maskedSensitive('nid')) : '—' }}</dd>
                </dl>
                @if (! $revealed && $employee->nid_last4)
                    @allowed('hr.employee.nid')
                        <form method="POST" action="{{ route('panel.employees.nid', $employee) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>
                            @csrf
                            <x-form.text name="reason" id="nid_reason" :label="__('hr.nid.why')" maxlength="200" required />
                            <button type="submit" class="btn-secondary">{{ __('hr.nid.show') }}</button>
                        </form>
                        <p class="help">{{ __('hr.nid.help') }}</p>
                    @endallowed
                @endif
                @if ($employee->photo_path)
                    @allowed('hr.employee.manage')<form method="POST" action="{{ route('panel.employees.photo.remove', $employee) }}" class="mt-3">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-red-700">{{ __('hr.photo_remove') }}</button></form>@endallowed
                @endif
            </section>

            @include('documents::partials.attached', ['owner' => $employee, 'only' => 'papers'])
        </div>

        <aside class="space-y-4">
            {{-- Batch 21 (M33.04) --}}
            @include('asset_care::partials.still_has', ['partyId' => (string) $employee->party_id, 'membershipId' => $employee->membership_id])
            @allowed('hr.attendance.view')
                <section class="card" aria-labelledby="month-title">
                    <h2 id="month-title" class="mb-2 font-semibold">{{ __('hr_attendance.this_month') }}</h2>
                    <dl class="grid grid-cols-2 gap-2 text-sm">
                        @foreach (['present', 'late', 'half', 'absent', 'leave', 'not_marked'] as $key)<dt class="text-gray-500">{{ __('hr_attendance.figures.'.$key) }}</dt><dd class="text-right font-medium">{{ Display::number($figures[$key]) }}</dd>@endforeach
                    </dl>
                </section>
            @endallowed

            @if ($worker)
                @allowed('agri.labor.worker.view')<section class="card text-sm"><p>{{ __('hr.worker.also') }}</p><a href="{{ route('panel.workers.show', $worker) }}" class="btn-link !px-0">{{ __('hr.worker.farm_page') }}</a></section>@endallowed
            @endif
            @allowed('core.party.party.view')<p class="text-sm"><a href="{{ route('panel.parties.show', $employee->party) }}" class="btn-link !px-0">{{ __('hr.party_page') }}</a></p>@endallowed

            @allowed('hr.employee.manage')
                <section class="card" aria-labelledby="move-title">
                    <h2 id="move-title" class="mb-2 font-semibold">{{ __('hr.move.title') }}</h2>
                    <form method="POST" action="{{ route('panel.employees.move', $employee) }}" class="space-y-3" novalidate>
                        @csrf
                        <div class="space-y-1 text-sm">
                            @foreach ($moves as $i => $move)<label class="flex items-center gap-2"><input type="radio" name="action" value="{{ $move }}" @checked(old('action', $moves[0]) === $move)> {{ __('hr.move.'.$move) }}</label>@endforeach
                            @error('action')<p class="error">{{ $message }}</p>@enderror
                        </div>
                        <x-form.date name="day" :label="__('hr.move.day')" :value="$today" :max="$today" required />
                        <x-form.text name="reason" id="move_reason" :label="__('hr.move.reason')" maxlength="200" />
                        @if (in_array('left', $moves, true))<p class="help">{{ __('hr.move.left_help') }}</p>@endif
                        <button type="submit" class="btn-secondary">{{ __('hr.move.do') }}</button>
                    </form>
                </section>
            @endallowed

            <section class="card" aria-labelledby="steps-title">
                <h2 id="steps-title" class="mb-2 font-semibold">{{ __('hr.steps_title') }}</h2>
                <ol class="space-y-2 text-sm">
                    @foreach ($employee->steps as $step)<li><span class="font-medium">{{ __('hr.steps.'.$step->action) }}</span> · {{ Display::date($step->on_day) }}@if ($step->note)<span class="block text-gray-600">{{ $step->note }}</span>@endif<span class="block text-xs text-gray-500">{{ $step->user?->name }}</span></li>@endforeach
                </ol>
            </section>
        </aside>
    </div>
</x-layouts.panel>
