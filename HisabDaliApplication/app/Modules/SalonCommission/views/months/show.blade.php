{{-- M42.04 One person's month for the office. Needs $staff, $month, $closed, $sum, $lines, $changes, $mayChange, $formKey, $formats. Added by hand (batch 26). --}}
<x-layouts.panel :title="$staff->name.': '.__('salon_commission.title')">
    <a href="{{ route('panel.salon_commission.index', ['month' => $month]) }}" class="btn-link !px-0">← {{ __('salon_commission.one.back') }}</a>
    <h1 class="mb-3 mt-1 text-xl font-semibold sm:text-2xl">{{ $staff->name }}</h1>
    @include('vehicle_costs::partials.month', ['go' => fn (string $m) => route('panel.salon_commission.show', [$staff, 'month' => $m])])
    <p class="mb-3 text-sm text-gray-600">{{ __($closed ? 'salon_commission.month.closed' : 'salon_commission.month.open') }}@if ($sum) · {{ __('salon_commission.by.'.$sum['by']) }}@endif</p>
    @include('salon_commission::partials.lines', ['mayRemove' => $mayChange && \App\Support\Access\Access::allows('service.salon.commission.manage'), 'links' => \App\Support\Access\Access::allows('service.salon.bill.view')])
    @include('fuel_logs::partials.formats', ['url' => fn (string $f) => route('panel.salon_commission.show', [$staff, 'month' => $month, 'export' => $f])])
    @if ($mayChange)@allowed('service.salon.commission.manage')
        <details class="card mt-4 max-w-2xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-semibold">{{ __('salon_commission.one.add_change') }}</summary>
            <form method="POST" action="{{ route('panel.salon_commission.changes.store', $staff) }}" class="mt-3 space-y-3" novalidate>@csrf
                <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="month" value="{{ $month }}">
                @error('month')<p class="error">{{ $message }}</p>@enderror
                <p class="text-sm text-gray-600">{{ __('salon_commission.one.change_help') }}</p>
                <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="side" :label="__('salon_commission.fields.side')" :options="__('salon_commission.sides')" value="plus" required /><x-form.number name="amount" :label="__('salon_commission.fields.amount')" required /></div>
                <x-form.text name="reason" :label="__('salon_commission.fields.reason')" maxlength="200" required />
                <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
            </form></details>
    @endallowed @endif
</x-layouts.panel>
