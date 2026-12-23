{{-- M79.11 Final settlements (/panel/staff_leaving). Needs $rows, $paid, $waiting, $confirmed. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\StaffLeaving\Support\Settlements; use App\Support\Access\Access; use App\Support\Display; $manage = Access::allows('hr.leaving.manage'); @endphp
<x-layouts.panel :title="__('staff_leaving.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_leaving.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('staff_leaving.intro') }}</p></div>
        @if ($manage)<a href="{{ route('panel.staff_leaving.create') }}" class="btn-primary">{{ __('staff_leaving.new') }}</a>@endif
    </div>
    @include('hr::partials.nav', ['at' => 'staff_leaving'])
    @include('staff_leaving::partials.links', ['at' => 'staff_leaving.title'])
    @include('staff_leaving::partials.confirm')

    @if ($waiting->isNotEmpty())
        <section class="card mb-4" aria-labelledby="waiting-title"><h2 id="waiting-title" class="font-semibold">{{ __('staff_leaving.waiting') }}</h2><p class="help">{{ __('staff_leaving.waiting_help') }}</p>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">@foreach ($waiting as $employee)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span>{{ $employee->displayName() }} <span class="text-gray-500">{{ __('staff_leaving.left_day', ['day' => Display::date($employee->left_on)]) }}</span></span>@if ($manage)<a href="{{ route('panel.staff_leaving.create', ['employee' => $employee->id]) }}" class="btn-secondary">{{ __('staff_leaving.make') }}</a>@endif</li>@endforeach</ul></section>
    @endif

    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('staff_leaving.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('staff_leaving.fields.employee_id') }}</th><th>{{ __('staff_leaving.fields.last_day') }}</th><th>{{ __('staff_leaving.fields.state') }}</th><th class="text-right">{{ __('staff_leaving.show.net') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)
                <tr><td><a href="{{ route('panel.staff_leaving.show', $row) }}" class="font-medium text-gray-900 hover:underline">{{ $row->getAttribute('name') }}</a><span class="block text-xs text-gray-500">{{ Display::digits($row->number) }}</span></td><td class="whitespace-nowrap">{{ Display::date($row->last_day) }}</td>
                    <td>@include('staff_leaving::partials.state', ['leaving' => $row, 'paid' => $paid[(string) $row->id], 'toPay' => Settlements::toPay($row)])</td>
                    <td class="whitespace-nowrap text-right">{{ $row->short_paisa > 0 ? Money::signed(-$row->short_paisa) : Money::show($row->net_paisa) }}</td></tr>
            @endforeach</tbody>
        </table></div>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.panel>
