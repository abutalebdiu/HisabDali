{{-- M79.10 Tax on the salary of one employee: the sum, the card, the months (/panel/staff_funds/tax/{employee}). Needs $employee, $on, $card, $month, $year, $rules, $sums, $rows, $years. Added by hand (batch 26). --}}
@php
    use App\Modules\Hr\Support\MonthClose; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $told = $card->told($year); $taka = fn (int $p) => $p > 0 ? Money::toTaka($p) : null; $f = fn (string $k) => __('salary_tax.fields.'.$k);
@endphp
<x-layouts.panel :title="$employee->displayName().' · '.__('salary_tax.title')">
    <a href="{{ route('panel.staff_funds.tax.index') }}" class="btn-link !px-0">← {{ __('salary_tax.title') }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ $employee->displayName() }} <span class="text-sm font-normal text-gray-600">{{ Display::digits($employee->number) }}@if ($employee->post) · {{ $employee->post->name }}@endif</span></h1>
    @unless ($on)@include('staff_funds::partials.off', ['part' => 'tax'])@endunless
    @error('run')<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror
    <div class="grid gap-4 lg:grid-cols-2">
        <section class="card !mt-0" aria-labelledby="sum-title">
            <h2 id="sum-title" class="font-semibold">{{ __('salary_tax.sum.title') }}</h2>
            <p class="mb-2 text-sm text-gray-600">{{ __('salary_tax.year') }} {{ Display::digits($year) }} · {{ __('salary_tax.month', ['month' => MonthClose::label($month)]) }} · {{ __('salary_tax.'.(! $card->exists ? 'no_card' : ($card->is_on ? 'card_on' : 'card_off'))) }}</p>
            @if (! $rules)<p class="text-sm text-amber-900">{{ __('salary_tax.no_year') }}</p>@else @unless ($rules->isConfirmed())<p class="mb-2 text-sm text-amber-900">{{ __('salary_tax.rates_open') }}</p>@endunless @include('staff_funds::partials.sums')@endif
        </section>
        <div class="space-y-4">
            <section class="card !mt-0" aria-labelledby="card-title">
                <h2 id="card-title" class="font-semibold">{{ __('salary_tax.card') }}</h2><p class="help mb-3">{{ __('salary_tax.card_help') }}</p>
                @if (Access::allows('hr.fund.manage'))
                    <form method="POST" action="{{ route('panel.staff_funds.tax.save', $employee) }}" class="space-y-3" novalidate>@csrf @method('PUT')<input type="hidden" name="year" value="{{ $year }}">
                        <x-form.select name="category" :label="$f('category')" :options="__('salary_tax.categories')" :value="$card->category ?? 'general'" required />
                        <x-form.number name="dependants" :label="$f('dependants')" :value="(int) $card->dependants ?: null" :decimals="0" :help="__('salary_tax.help.dependants')" />
                        <x-form.number name="tin" :label="$f('tin')" :decimals="0" :help="$card->tin_last4 ? __('salary_tax.help.tin', ['last' => '••••'.Display::digits($card->tin_last4)]) : null" maxlength="20" />
                        @if ($card->tin_last4)<x-form.checkbox name="no_tin" :label="$f('no_tin')" />@endif
                        <x-form.number name="investment" :label="$f('investment')" :value="$taka($told['investment'])" :help="__('salary_tax.help.investment')" />
                        <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="before_income" :label="$f('before_income')" :value="$taka($told['income'])" /><x-form.number name="before_tax" :label="$f('before_tax')" :value="$taka($told['tax'])" /></div>
                        <p class="help">{{ __('salary_tax.help.before', ['year' => Display::digits($year)]) }}</p>
                        <x-form.checkbox name="is_on" :label="$f('is_on')" :checked="$card->is_on" />
                        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
                    </form>
                @else
                    <dl class="grid grid-cols-[1fr_auto] gap-y-1 text-sm"><dt>{{ $f('category') }}</dt><dd>{{ __('salary_tax.categories.'.($card->category ?? 'general')) }}</dd><dt>{{ $f('tin') }}</dt><dd>{{ $card->tin_last4 ? '••••'.Display::digits($card->tin_last4) : '—' }}</dd><dt>{{ $f('investment') }}</dt><dd>{{ Money::show($told['investment']) }}</dd></dl>
                @endif
            </section>
            <section class="card" aria-labelledby="months-title"><h2 id="months-title" class="mb-2 font-semibold">{{ __('salary_tax.months_title') }}</h2>
                @if ($rows->isEmpty())<p class="text-sm text-gray-600">{{ __('salary_tax.none') }}</p>@else<table class="table text-sm"><thead><tr><th>{{ __('salary_tax.certificate.month') }}</th><th class="text-right">{{ __('salary_tax.columns.pay') }}</th><th class="text-right">{{ __('salary_tax.columns.kept') }}</th></tr></thead><tbody>@foreach ($rows as $row)<tr><td>{{ MonthClose::label($row->month) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($row->pay_paisa) }}</td><td class="whitespace-nowrap text-right">{{ Money::show($row->tax_paisa) }}</td></tr>@endforeach</tbody></table>@endif
                <p class="mt-3 flex flex-wrap gap-x-4 text-sm">{{ __('salary_tax.certificate.open') }}: @foreach (array_slice($years, 0, 3) as $y)<a href="{{ route('panel.staff_funds.tax.certificate', [$employee, 'year' => $y]) }}" class="btn-link !px-0">{{ Display::digits($y) }}</a>@endforeach</p>
            </section>
        </div>
    </div>
</x-layouts.panel>
