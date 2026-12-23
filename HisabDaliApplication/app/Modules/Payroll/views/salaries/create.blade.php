{{-- M79.04 Pay from a day on. Needs $employee, $last, $terms, $allowances (key => name), $pieces, $rules, $startsOn. Works without javascript: every kind has its fields on the page. Added by hand (batch 19). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $plain = fn (int $v) => $v === 0 ? null : rtrim(rtrim(Money::toTaka($v), '0'), '.');
    $have = collect($terms['allowances'])->keyBy('key');
    $rates = collect($terms['pieces'])->keyBy('id');
    $kind = old('kind', $terms['kind']);
@endphp
<x-layouts.panel :title="__('payroll.salaries.new_for', ['name' => $employee->displayName()])">
    <a href="{{ route('panel.salaries.show', $employee) }}" class="btn-link !px-0">← {{ $employee->displayName() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ $last ? __('payroll.salaries.new') : __('payroll.salaries.write') }}: {{ $employee->displayName() }}</h1>
    <p class="mb-4 text-xs text-gray-500">{{ __('payroll.law') }} {{ __('payroll.rounding') }}</p>

    <form method="POST" action="{{ route('panel.salaries.store', $employee) }}" class="max-w-4xl space-y-4" novalidate>
        @csrf
        <section class="card grid gap-4 sm:grid-cols-2">
            <x-form.date name="starts_on" :label="__('payroll.fields.starts_on')" :value="$startsOn" :help="__('payroll.salaries.help.starts_on')" required />
            <x-form.select name="kind" :label="__('payroll.fields.kind')" :options="__('hr.pay_kinds')" :value="$terms['kind']" :help="__('payroll.salaries.help.kind')" required />
            <x-form.number name="basic" :label="__('payroll.fields.basic').' ('.__('payroll.fields.basic_'.(in_array($kind, \App\Modules\Payroll\Models\PayStructure::KINDS, true) ? $kind : 'monthly')).')'" :value="$plain($terms['basic_paisa'])" />
            <x-form.text name="note" :label="__('payroll.fields.note')" maxlength="200" />
        </section>

        <section class="card" aria-labelledby="allow-title">
            <h2 id="allow-title" class="font-semibold">{{ __('payroll.fields.allowances') }}</h2>
            <p class="help mb-3">{{ __('payroll.salaries.help.allow') }} {{ __('payroll.salaries.help.fixed_month') }} <a href="{{ route('panel.pay_items.index') }}" class="underline">{{ __('pay_items.title') }}</a></p>
            <div class="space-y-3">
                @foreach ($allowances as $key => $name)
                    @php $row = $have[$key] ?? null; @endphp
                    <div class="grid items-end gap-3 sm:grid-cols-[14rem_10rem_1fr]">
                        <p class="text-sm font-medium sm:pb-2">{{ $name }}</p>
                        <x-form.number :name="'allow['.$key.'][value]'" :value="$row ? $plain($row['value']) : null" :aria-label="$name" />
                        <x-form.select :name="'allow['.$key.'][way]'" :options="__('payroll.ways')" :value="$row['way'] ?? 'taka'" :aria-label="__('payroll.fields.way')" />
                    </div>
                @endforeach
            </div>
        </section>

        <section class="card" aria-labelledby="over-title">
            <h2 id="over-title" class="mb-1 font-semibold">{{ __('payroll.fields.over_way') }}</h2>
            <p class="help mb-3">{{ __('payroll.salaries.help.over', ['hours' => Display::number($rules['month_hours'])]) }}</p>
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.select name="over_way" :label="__('payroll.fields.over_way')" :options="__('payroll.over_ways')" :value="$terms['over_way']" required />
                <x-form.number name="over_times" :label="__('payroll.fields.over_times')" :value="$plain($terms['over_times'])" />
                <x-form.number name="over_taka" :label="__('payroll.fields.over_taka')" :value="$plain($terms['over_paisa'])" />
            </div>
        </section>

        <section class="card">
            <x-form.select name="absence_by" :label="__('payroll.fields.absence_by')" :options="__('payroll.absence_ways')" :value="$terms['absence_by'] ?? null" :help="__('payroll.salaries.help.absence', ['rule' => __('payroll.absence_ways.'.$rules['absence_by'])])" />
        </section>

        <details class="card" @if ($kind === 'piece') open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('hr.pay_kinds.piece') }}: {{ __('payroll.fields.piece') }}</summary>
            <p class="help mb-3">{{ __('payroll.salaries.help.piece') }} <a href="{{ route('panel.pay_items.index') }}" class="underline">{{ __('pay_items.title') }}</a></p>
            @error('piece')<p class="error">{{ $message }}</p>@enderror
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach ($pieces as $piece)<x-form.number :name="'piece['.$piece->id.']'" :label="$piece->name.($piece->unit ? ' ('.$piece->unit.')' : '')" :value="isset($rates[(string) $piece->id]) ? $plain($rates[(string) $piece->id]['rate_paisa']) : null" />@endforeach
            </div>
        </details>

        <details class="card" @if ($kind === 'commission') open @endif>
            <summary class="cursor-pointer font-semibold">{{ __('hr.pay_kinds.commission') }}</summary>
            <p class="help mb-3">{{ __('payroll.salaries.help.commission') }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="commission_from" :label="__('payroll.fields.commission_from')" :options="\App\Modules\SalonCommission\Support\PaySalon::ways($terms['commission_from'])" :value="$terms['commission_from']" />
                <x-form.number name="commission_percent" :label="__('payroll.fields.commission_percent')" :value="$plain($terms['commission_bp'])" />
            </div>
        </details>

        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ route('panel.salaries.show', $employee) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
