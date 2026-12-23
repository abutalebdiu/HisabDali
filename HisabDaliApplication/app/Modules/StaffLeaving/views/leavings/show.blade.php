{{--
    M79.11 One settlement (/panel/staff_leaving/{id}): sums, what to look at,
    things to give back, checking, approving, paying, undoing. Needs $leaving,
    $today, $warnings, $look, $things, $owed, $out, $paid, $toPay, $needsOther,
    $own, $confirmed, $settings, $accounts, $account, $key. Added by hand (batch 26).
--}}
@php
    use App\Modules\AssetCare\Models\AssetAssignment; use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Modules\StaffLeaving\Models\StaffLeavingLine; use App\Modules\StaffLeaving\Support\LeavingSettings; use App\Modules\StaffLeaving\Support\Say; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('hr.leaving.manage') && ! $own;
    $approve = Access::allows('hr.leaving.approve') && ! $own;
    $open = $leaving->isOpen();
    $facts = $leaving->facts;
    $lines = $leaving->lines;
    $ready = $leaving->employee->isLeft() && $leaving->employee->left_on->toDateString() === $leaving->last_day->toDateString();
    $day = fn ($at) => Display::date($at->copy()->timezone('Asia/Dhaka'));
    $t = fn (string $key, array $fill = []) => __('staff_leaving.show.'.$key, $fill);
@endphp
<x-layouts.panel :title="$leaving->getAttribute('name').' · '.__('staff_leaving.label', ['number' => Display::digits($leaving->number)])">
    <a href="{{ route('panel.staff_leaving.index') }}" class="btn-link !px-0">← {{ __('staff_leaving.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ $leaving->getAttribute('name') }} @include('staff_leaving::partials.state')</h1><p class="text-sm text-gray-600">{{ __('staff_leaving.label', ['number' => Display::digits($leaving->number)]) }}</p></div>
        <div class="flex flex-wrap gap-2"><a href="{{ route('panel.staff_leaving.print', $leaving) }}" class="btn-secondary">{{ $t('print') }}</a>
            @if ($manage && $leaving->employee->isLeft())<a href="{{ route('panel.staff_certificates.create', ['employee' => $leaving->employee_id]) }}" class="btn-secondary">{{ $t('certificate') }}</a>@endif</div>
    </div>
    @include('staff_leaving::partials.confirm')
    @foreach (['leaving', 'looked', 'version', 'key', 'at', 'thing_state', 'certificate'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($own)<p class="card mb-3 text-sm">{{ $t('own') }}</p>@endif

    <dl class="mb-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        @foreach (['earn' => $leaving->earn_paisa, 'cut' => $leaving->cut_paisa, 'advance' => $leaving->advance_paisa] + ($leaving->short_paisa > 0 ? ['short' => $leaving->short_paisa] : ['net' => $leaving->net_paisa]) as $name => $paisa)
            <div class="rounded-lg border border-gray-200 bg-white px-3 py-2"><dt class="text-xs text-gray-500">{{ $t($name) }}</dt><dd class="text-lg font-semibold">{{ Money::show($paisa) }}</dd></div>
        @endforeach
    </dl>
    <p class="mb-1 text-sm text-gray-600">{{ $t('by', ['name' => $leaving->maker?->name ?? '—']) }}@if ($leaving->checked_at) · {{ $t('checked_by', ['name' => $leaving->checker?->name ?? '—', 'day' => $day($leaving->checked_at)]) }}@endif @if ($leaving->approved_at) · {{ $t('approved_by', ['name' => $leaving->approver?->name ?? '—', 'day' => $day($leaving->approved_at)]) }} · {{ $t('in_books', ['day' => Display::date($leaving->entry_date)]) }}@endif</p>
    @if ($leaving->reversed_at)<p class="mb-1 text-sm text-rose-800">{{ $t('reversed_why', ['reason' => $leaving->reverse_reason]) }}</p>@endif
    @if ($leaving->pay_by && ($open || $leaving->isApproved()))<p class="mb-3 text-sm text-gray-600">{{ $t('pay_by', ['day' => Display::date($leaving->pay_by), 'count' => Display::number((int) LeavingSettings::get('pay_within_days'))]) }}</p>@endif

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            @if ($warnings !== [])
                <ul class="card list-disc space-y-1 border-amber-300 bg-amber-50 ps-8 text-sm text-amber-900">@foreach ($warnings as $warning)<li>{{ Say::warning($warning) }}@if ($warning['key'] === 'no_leave_kinds' && Access::allows('core.business.settings.update')) <a href="{{ route('panel.staff_leaving.settings') }}" class="underline">{{ $t('settings') }}</a>@endif</li>@endforeach</ul>
            @endif

            <section class="card" aria-labelledby="sums-title"><h2 id="sums-title" class="font-semibold">{{ $t('sums') }}</h2>
                <ul class="divide-y divide-gray-100">@foreach ($lines as $line)@include('staff_leaving::partials.line', ['may' => $manage && $open])@endforeach</ul>
                <div class="mt-2 space-y-1 border-t border-gray-100 pt-2 text-xs text-gray-600">
                    @foreach ((array) ($facts['in_run'] ?? []) as $month)<p>{{ $t('in_run', ['month' => MonthClose::label($month)]) }}</p>@endforeach
                    @if ($open && $lines->where('key', 'wages')->where('included', true)->isNotEmpty())<p>{{ $t('wages_here') }}</p>@endif
                    @if (($facts['set_aside'] ?? 0) > 0)<p>{{ $t('set_aside', ['amount' => Money::show((int) $facts['set_aside'])]) }}</p>@endif
                    @if ($open && ($facts['keeps'] ?? false))<p>{{ $t('tax_kept', ['amount' => Money::show((int) ($facts['tax_kept'] ?? 0))]) }}</p>@endif
                    @if ($open && $out - $leaving->advance_paisa > 0)<p>{{ $t('out_after', ['amount' => Money::show($out - $leaving->advance_paisa)]) }}</p>@endif
                </div>
            </section>

            @if ($manage && $open)
                <details class="card" @if ($errors->hasAny(['new_key', 'new_amount', 'new_name'])) open @endif><summary class="cursor-pointer font-semibold">{{ $t('add') }}</summary><p class="help">{{ $t('add_help') }}</p>
                    <form method="POST" action="{{ route('panel.staff_leaving.add', $leaving) }}" class="mt-3 grid gap-4 sm:grid-cols-3" novalidate>@csrf
                        <x-form.select name="new_key" :label="__('staff_leaving.fields.new_key')" :options="array_intersect_key(__('staff_leaving.keys'), array_flip(StaffLeavingLine::BY_HAND))" required />
                        <x-form.number name="new_amount" :label="__('staff_leaving.fields.new_amount')" required />
                        <x-form.text name="new_name" :label="__('staff_leaving.fields.new_name')" maxlength="120" required />
                        <div class="sm:col-span-3"><button type="submit" class="btn-secondary">{{ $t('add_do') }}</button></div></form></details>
            @endif

            @if ($open)
                @unless ($ready)<p class="card text-sm text-amber-900">{{ $t('not_left') }}</p>@endunless
                @if ($manage)
                    <section class="flex flex-wrap items-center gap-2">
                        @if (! $ready && $leaving->last_day->toDateString() <= $today)
                            <form method="POST" action="{{ route('panel.staff_leaving.update', $leaving) }}">@csrf @method('PUT')@foreach (['why' => $leaving->why, 'job_kind' => $leaving->job_kind, 'last_day' => $leaving->last_day->toDateString(), 'notice_on' => $leaving->notice_on?->toDateString(), 'service_from' => $leaving->service_from->toDateString(), 'note' => $leaving->note] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach<button type="submit" class="btn-primary">{{ $t('mark_left') }}</button></form>
                        @endif
                        @if ($leaving->state === 'draft')<form method="POST" action="{{ route('panel.staff_leaving.check', $leaving) }}">@csrf<input type="hidden" name="version" value="{{ $leaving->version }}"><button type="submit" class="btn-primary">{{ $t('check') }}</button></form>@endif
                        <form method="POST" action="{{ route('panel.staff_leaving.work', $leaving) }}">@csrf<button type="submit" class="btn-secondary">{{ $t('work') }}</button></form>
                        <form method="POST" action="{{ route('panel.staff_leaving.drop', $leaving) }}">@csrf @method('DELETE')<button type="submit" class="btn-link text-red-700">{{ $t('drop') }}</button></form>
                    </section>
                @endif
            @endif

            @if ($leaving->state === 'checked' && $approve && $ready)
                <section class="card" aria-labelledby="approve-title"><h2 id="approve-title" class="font-semibold">{{ $t('approve') }}</h2><p class="mt-1 text-sm text-gray-600">{{ $t('approve_help') }}</p>
                    @if ($needsOther)<p class="mt-2 text-sm text-amber-800">{{ $t('other_person') }}</p>
                    @else<form method="POST" action="{{ route('panel.staff_leaving.approve', $leaving) }}" class="mt-3 max-w-md space-y-3" novalidate>@csrf<input type="hidden" name="version" value="{{ $leaving->version }}">
                        <x-form.date name="day" :label="__('staff_leaving.fields.day')" :value="$leaving->last_day->toDateString()" :max="$today" required />
                        @if ($look !== [])<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="looked" value="1" class="h-5 w-5 rounded border-gray-300"> {{ $t('looked') }}</label>@endif
                        <button type="submit" class="btn-primary">{{ $t('approve') }}</button></form>@endif</section>
            @endif

            @if ($leaving->isApproved() && $toPay > 0)
                <section class="card" aria-labelledby="pay-title"><h2 id="pay-title" class="font-semibold">{{ $t('pay') }}</h2>
                    <p class="mt-1 text-sm">{{ $t('paid') }}: <span class="font-semibold">{{ Money::show($paid) }}</span> · {{ $t('left') }}: <span class="font-semibold">{{ Money::show($toPay - $paid) }}</span></p>
                    @if ($paid >= $toPay)<p class="mt-1 text-sm text-emerald-800">{{ $t('all_paid') }}</p>
                    @else<p class="text-sm text-gray-600">{{ $t('owed_all') }}: {{ Money::signed($owed) }}@if ($owed > $toPay - $paid) · {{ $t('owed_before', ['amount' => Money::show($owed - ($toPay - $paid))]) }}@endif</p>
                        @if ($approve && $owed > 0)<p class="help">{{ $t('pay_help') }}</p>
                            <form method="POST" action="{{ route('panel.staff_leaving.pay', $leaving) }}" class="mt-3 grid gap-4 sm:grid-cols-2" novalidate>@csrf<input type="hidden" name="key" value="{{ old('key', $key) }}">
                                <x-form.number name="pay_amount" :label="__('staff_leaving.fields.pay_amount')" :value="Money::toTaka($owed)" required /><x-form.select name="account_id" :label="__('staff_leaving.fields.account_id')" :options="$accounts" :value="$account" required />
                                <x-form.date name="pay_day" :label="__('staff_leaving.fields.pay_day')" :value="$today" :max="$today" required /><x-form.text name="reference" :label="__('staff_leaving.fields.reference')" maxlength="60" />
                                <div class="sm:col-span-2"><button type="submit" class="btn-primary">{{ $t('pay_do') }}</button></div></form>@endif
                    @endif
                    @allowed('hr.salary.view')<p class="mt-3 text-sm"><a href="{{ route('panel.staff_book.show', $leaving->employee_id) }}" class="btn-link !px-0">{{ $t('book') }}</a></p>@endallowed</section>
            @endif
            @if ($leaving->isApproved() && $out > 0)<p class="card text-sm text-amber-900">{{ $t('out_now', ['amount' => Money::show($out)]) }}</p>@endif

            @if ($leaving->isApproved() && $approve)
                <details class="card" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-semibold">{{ $t('reverse') }}</summary><p class="mt-1 text-sm text-gray-600">{{ $t('reverse_help') }}</p>
                    <form method="POST" action="{{ route('panel.staff_leaving.reverse', $leaving) }}" class="mt-3 flex flex-wrap items-end gap-2" novalidate>@csrf<div class="min-w-[14rem] flex-1"><x-form.text name="reason" :label="__('staff_leaving.fields.reason')" maxlength="200" required /></div><button type="submit" class="btn-danger">{{ $t('reverse') }}</button></form></details>
            @endif
        </div>

        <aside class="space-y-4">
            <section class="card text-sm" aria-labelledby="terms-title"><h2 id="terms-title" class="mb-2 font-semibold">{{ $t('terms') }}</h2>
                <dl class="grid grid-cols-[8rem_1fr] gap-x-3 gap-y-2">
                    <dt class="text-gray-500">{{ __('staff_leaving.fields.why') }}</dt><dd>{{ $leaving->whyLabel() }}</dd><dt class="text-gray-500">{{ __('staff_leaving.fields.job_kind') }}</dt><dd>{{ __('staff_leaving.job_kinds.'.$leaving->job_kind) }}</dd>
                    <dt class="text-gray-500">{{ __('staff_leaving.fields.last_day') }}</dt><dd>{{ Display::date($leaving->last_day) }}</dd><dt class="text-gray-500">{{ __('staff_leaving.fields.notice_on') }}</dt><dd>{{ $leaving->notice_on ? Display::date($leaving->notice_on) : '—' }}</dd>
                    <dt class="text-gray-500">{{ __('staff_leaving.service.title') }}</dt><dd>{{ Say::service($facts['service'] ?? ['years' => 0, 'months' => 0, 'days' => 0]) }}<span class="block text-xs text-gray-500">{{ Display::date($leaving->service_from) }} –</span></dd>
                    @if ($leaving->note)<dt class="text-gray-500">{{ __('staff_leaving.fields.note') }}</dt><dd class="whitespace-pre-line">{{ $leaving->note }}</dd>@endif
                </dl>
                @if ($manage && $open)<details class="mt-3" @if ($errors->hasAny(['why', 'job_kind', 'last_day', 'notice_on', 'service_from', 'note'])) open @endif><summary class="btn-link !px-0 cursor-pointer">{{ $t('terms_edit') }}</summary>
                    <form method="POST" action="{{ route('panel.staff_leaving.update', $leaving) }}" class="mt-3 space-y-3" novalidate>@csrf @method('PUT')
                        @include('staff_leaving::partials.fields', ['employee' => $leaving->employee, 'values' => ['why' => $leaving->why, 'job_kind' => $leaving->job_kind, 'last_day' => $leaving->last_day->toDateString(), 'notice_on' => $leaving->notice_on?->toDateString(), 'service_from' => $leaving->service_from->toDateString(), 'note' => $leaving->note], 'new' => false])
                        <button type="submit" class="btn-secondary">{{ $t('save') }}</button></form></details>@endif
            </section>

            <section class="card text-sm" aria-labelledby="things-title"><h2 id="things-title" class="font-semibold">{{ $t('things') }}</h2>
                @if ($things->isEmpty())<p class="mt-1 text-gray-600">{{ $t('things_none') }}</p>
                @else<ul class="mt-2 space-y-3">@foreach ($things as $thing)<li><p>{{ $thing->asset->label() }}</p>
                    @if ($manage && Access::allows('core.asset.holder.manage'))<form method="POST" action="{{ route('panel.staff_leaving.back', [$leaving, $thing]) }}" class="mt-1 flex flex-wrap items-center gap-2">@csrf<select name="thing_state" class="input !w-auto" aria-label="{{ __('staff_leaving.fields.thing_state') }}">@foreach (AssetAssignment::STATES as $state)<option value="{{ $state }}">{{ __('asset_care.asset_states.'.$state) }}</option>@endforeach</select><button type="submit" class="btn-secondary">{{ $t('things_do') }}</button></form>@endif</li>@endforeach</ul><p class="help">{{ $t('things_help') }}</p>@endif
            </section>
        </aside>
    </div>
</x-layouts.panel>
