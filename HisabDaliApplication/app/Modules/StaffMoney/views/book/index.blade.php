{{-- M79.09 Everybody with what they are owed and have out (/panel/staff_book). Needs $rows, $section, $sections, $owedSum, $outSum. Added by hand (batch 19). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $pay = Access::allows('hr.salary.pay'); @endphp
<x-layouts.panel :title="__('staff_money.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_money.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('staff_money.intro') }}</p></div>
        @if ($pay)<div class="flex flex-wrap gap-2"><a href="{{ route('panel.staff_advances.create') }}" class="btn-secondary">{{ __('staff_advances.new') }}</a><a href="{{ route('panel.staff_payments.create') }}" class="btn-primary">{{ __('staff_money.pay_many') }}</a></div>@endif
    </div>
    @include('hr::partials.nav', ['at' => 'staff_book'])
    @include('staff_money::partials.links', ['at' => 'staff_money.title'])
    <div class="mb-4 grid max-w-2xl gap-3 sm:grid-cols-2">
        <div class="card"><p class="text-sm text-gray-500">{{ __('staff_money.owed_sum') }}</p><p class="text-2xl font-bold">{{ Money::show($owedSum) }}</p></div>
        <div class="card"><p class="text-sm text-gray-500">{{ __('staff_money.out_sum') }}</p><p class="text-2xl font-bold">{{ Money::show($outSum) }}</p></div>
    </div>
    <form method="GET" action="{{ route('panel.staff_book.index') }}" class="mb-4 flex flex-wrap items-end gap-2">
        @if ($sections)<div><label for="section" class="label">{{ __('hr.fields.section_id') }}</label><select id="section" name="section" class="input"><option value="">{{ __('hr.all_sections') }}</option>@foreach ($sections as $id => $name)<option value="{{ $id }}" @selected($section === $id)>{{ $name }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('hr_attendance.open') }}</button>@endif
        <a href="{{ route('panel.staff_book.csv', array_filter(['section' => $section])) }}" class="btn-secondary">CSV</a>
    </form>
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('staff_money.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('hr.fields.name') }}</th><th class="text-right">{{ __('staff_money.owed') }}</th><th class="text-right">{{ __('staff_money.out') }}</th><th class="text-right">{{ __('ui.actions') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)
                <tr>
                    <td><a href="{{ route('panel.staff_book.show', $row['employee']) }}" class="font-medium text-emerald-700 hover:underline">{{ $row['employee']->displayName() }}</a><span class="block text-xs text-gray-500">{{ Display::digits($row['employee']->number) }}@if ($row['employee']->post) · {{ $row['employee']->post->name }}@endif @if ($row['employee']->isLeft()) · {{ __('hr.states.left') }}@endif</span></td>
                    <td class="whitespace-nowrap text-right">@if ($row['owed'] < 0)<span class="text-rose-700">{{ __('staff_money.overpaid') }} {{ Money::show($row['owed']) }}</span>@else{{ $row['owed'] === 0 ? '—' : Money::show($row['owed']) }}@endif</td>
                    <td class="whitespace-nowrap text-right">{{ $row['out'] === 0 ? '—' : Money::signed($row['out']) }}</td>
                    <td class="whitespace-nowrap text-right">@if ($pay && $row['owed'] > 0)<a href="{{ route('panel.staff_payments.create', ['employee' => $row['employee']->id]) }}" class="btn-link">{{ __('staff_money.pay') }}</a>@endif</td>
                </tr>
            @endforeach</tbody>
        </table></div>
    @endif
    <p class="help">{{ __('staff_money.books') }}</p>
</x-layouts.panel>
