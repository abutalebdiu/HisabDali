{{-- M79.04 The same pay for others. Needs $structure, $people, $now, $startsOn. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $ticked = (array) old('employees', []); @endphp
<x-layouts.panel :title="__('payroll.salaries.copy_title')">
    <a href="{{ route('panel.salaries.show', $structure->employee) }}" class="btn-link !px-0">← {{ $structure->employee->displayName() }}</a>
    <h1 class="mb-1 mt-1 text-xl font-semibold sm:text-2xl">{{ __('payroll.salaries.copy_title') }}</h1>
    <p class="mb-4 max-w-3xl text-sm text-gray-600">{{ __('payroll.salaries.copy_help', ['name' => $structure->employee->displayName()]) }}</p>
    <section class="card mb-4 max-w-4xl">@include('payroll::partials.terms', ['terms' => $structure->terms(), 'rules' => \App\Modules\Payroll\Support\PayrollSettings::of(\App\Support\Access\CurrentBusiness::get())])</section>
    @if ($people->isEmpty())
        <p class="card text-gray-600">{{ __('payroll.salaries.none_ticked') }}</p>
    @else
        <form method="POST" action="{{ route('panel.salaries.copy.store', $structure) }}" class="max-w-4xl space-y-4" novalidate>
            @csrf
            <section class="card max-w-sm"><x-form.date name="starts_on" :label="__('payroll.fields.starts_on')" :value="$startsOn" required /></section>
            @error('employees')<p class="error" role="alert">{{ $message }}</p>@enderror
            <div class="card overflow-x-auto p-0"><table class="table"><tbody>
                @foreach ($people as $e)
                    @php $id = (string) $e->id; @endphp
                    <tr><td><label class="flex items-center gap-2"><input type="checkbox" name="employees[]" value="{{ $id }}" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(in_array($id, $ticked, true))> {{ $e->displayName() }} <span class="text-xs text-gray-500">{{ Display::digits($e->number) }}@if ($e->post) · {{ $e->post->name }}@endif</span></label></td>
                        <td class="text-right text-gray-600">{{ isset($now[$id]) ? __('hr.pay_kinds.'.$now[$id]->kind).' · '.Money::show($now[$id]->basic_paisa) : __('payroll.salaries.no_pay') }}</td></tr>
                @endforeach
            </tbody></table></div>
            <button type="submit" class="btn-primary">{{ __('payroll.salaries.copy_do') }}</button>
        </form>
    @endif
</x-layouts.panel>
