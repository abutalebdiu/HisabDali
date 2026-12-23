{{-- M20.01 Complaints at HisabDali (/admin/complaints). Needs $complaints, $tab, $counts, $search, $kind, $about (order, service, other or null). Added by hand (batch 15). --}}
@php use App\Modules\Complaints\Models\Complaint; use App\Modules\Complaints\Support\ComplaintSettings; use App\Support\Display; $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—'; @endphp
<x-layouts.admin :title="__('complaint.admin.title')">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-xl font-semibold">{{ __('complaint.admin.title') }}</h1>
        <a href="{{ route('admin.complaints.settings') }}" class="btn-secondary">{{ __('complaint.admin.settings') }}</a>
    </div>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('complaint.admin.intro', ['hours' => Display::number((int) ComplaintSettings::get('due_hours'))]) }}</p>
    @include('sellers::partials.status_tabs', ['route' => 'admin.complaints.index', 'statuses' => __('complaint.admin.tabs'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search, 'kind' => $kind, 'about' => $about]])

    <form method="GET" action="{{ route('admin.complaints.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('complaint.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <select name="about" class="input max-w-xs" aria-label="{{ __('complaint_service.filter') }}">
            <option value="">{{ __('complaint_service.filter_all') }}</option>
            @foreach (__('complaint_service.abouts') as $key => $label)<option value="{{ $key }}" @selected($about === $key)>{{ $label }}</option>@endforeach
        </select>
        <select name="kind" class="input max-w-xs" aria-label="{{ __('complaint.about') }}">
            <option value="">{{ __('complaint.admin.all_kinds') }}</option>
            @foreach ([__('complaint_service.abouts.order') => Complaint::kindWords(Complaint::ORDER_KINDS), __('complaint_service.abouts.service') => Complaint::kindWords([...array_diff(Complaint::SERVICE_KINDS, Complaint::ORDER_KINDS), Complaint::WARRANTY, ...Complaint::PROVIDER_KINDS], true), __('complaint_service.abouts.other') => Complaint::kindWords(Complaint::OTHER_KINDS)] as $group => $words)<optgroup label="{{ $group }}">@foreach ($words as $key => $label)<option value="{{ $key }}" @selected($kind === $key)>{{ $label }}</option>@endforeach</optgroup>@endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '' || $kind !== null || $about !== null)<a href="{{ route('admin.complaints.index', ['status' => $tab]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
    </form>

    @if ($complaints->isEmpty())
        <p class="card text-gray-600">{{ $search === '' && $kind === null && $about === null ? __('complaint.admin.empty') : __('ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead><tr><th>{{ __('complaint.number') }}</th><th>{{ __('complaint.about') }}</th><th>{{ __('complaint.seller') }}</th><th>{{ __('complaint.person') }}</th><th>{{ __('complaint.state') }}</th><th>{{ __('complaint.due') }}</th><th>{{ __('complaint.taker') }}</th></tr></thead>
                <tbody>
                    @foreach ($complaints as $complaint)
                        <tr>
                            <td class="whitespace-nowrap font-mono"><a href="{{ route('admin.complaints.show', $complaint->number) }}" class="text-indigo-700 hover:underline">{{ $complaint->number }}</a>@if ($complaint->order)<span class="block text-xs text-gray-500">{{ $complaint->order->number }}</span>@endif @if ($complaint->booking)<span class="block text-xs text-gray-500">{{ $complaint->booking->number }}</span>@endif</td>
                            <td>{{ $complaint->kindLabel() }}@if ($complaint->isService())<span class="block text-xs text-gray-500">{{ __('complaint_service.abouts.service') }}@if ($complaint->isBy(Complaint::SELLER)) · {{ __('complaint_service.from_provider') }}@endif</span>@endif</td>
                            <td>{{ $complaint->business?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap">{{ $complaint->person_name }}<span class="block text-xs text-gray-500">{{ Display::digits($complaint->maskedMobile()) }}</span></td>
                            <td>@include('complaints::partials.state')</td>
                            <td class="whitespace-nowrap">{{ $time($complaint->isOpen() ? $complaint->due_by : $complaint->closed_at) }}</td>
                            <td>{{ $complaint->taker?->name ?? __('complaint.nobody') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $complaints->links() }}</div>
    @endif
</x-layouts.admin>
