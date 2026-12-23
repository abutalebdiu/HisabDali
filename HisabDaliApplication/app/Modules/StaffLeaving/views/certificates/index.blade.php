{{-- M79.11 Papers for employees (/panel/staff_certificates). Needs $rows. Added by hand (batch 26). --}}
@php use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('staff_certificates.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('staff_certificates.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('staff_certificates.intro') }}</p></div>
        @allowed('hr.leaving.manage')<a href="{{ route('panel.staff_certificates.create') }}" class="btn-primary">{{ __('staff_certificates.new') }}</a>@endallowed
    </div>
    @include('hr::partials.nav', ['at' => 'staff_leaving'])
    @include('staff_leaving::partials.links', ['at' => 'staff_certificates.title'])
    @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('staff_certificates.none') }}</p>
    @else
        <div class="card overflow-x-auto p-0"><table class="table">
            <thead><tr><th>{{ __('staff_certificates.fields.number') }}</th><th>{{ __('staff_certificates.fields.employee_id') }}</th><th>{{ __('staff_certificates.fields.kind') }}</th><th>{{ __('staff_certificates.fields.state') }}</th></tr></thead>
            <tbody>@foreach ($rows as $row)<tr @class(['text-gray-500' => $row->state === 'cancelled'])><td class="whitespace-nowrap"><a href="{{ route('panel.staff_certificates.show', $row) }}" class="btn-link !px-0">{{ Display::digits($row->number) }}</a></td><td>{{ $row->getAttribute('name') }}</td><td>{{ __('staff_certificates.kinds.'.$row->kind) }}</td><td>{{ __('staff_certificates.states.'.$row->state) }}@if ($row->given_on)<span class="block text-xs text-gray-500">{{ Display::date($row->given_on) }}</span>@endif</td></tr>@endforeach</tbody>
        </table></div><div class="mt-4">{{ $rows->links() }}</div>
    @endif
    <p class="mt-4 max-w-3xl text-xs text-gray-600">{{ __('staff_certificates.no_public') }}</p>
</x-layouts.panel>
