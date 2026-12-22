{{-- M24.05 Licences to check (/admin/seller-licences). Added by hand (batch 10). --}}
@php use App\Support\Display; @endphp

<x-layouts.admin :title="__('seller_licences.review.list_title')">
    <h1 class="text-xl font-semibold">{{ __('seller_licences.review.list_title') }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('seller_licences.review.intro') }}</p>

    @include('sellers::partials.status_tabs', ['route' => 'admin.seller_licences.index', 'statuses' => __('seller_licences.options.status'), 'status' => $status, 'counts' => $counts, 'keep' => ['q' => $search, 'type' => $type]])

    <form method="GET" action="{{ route('admin.seller_licences.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $status }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('seller_licences.review.search_hint') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <select name="type" class="input max-w-[14rem]" aria-label="{{ __('seller_licences.fields.licence_type') }}">
            <option value="">{{ __('seller_licences.review.every_type') }}</option>
            @foreach (__('seller_licences.options.licence_type') as $key => $label)
                <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
        @if ($search !== '' || $type !== '')
            <a href="{{ route('admin.seller_licences.index', ['status' => $status]) }}" class="btn-link">{{ __('ui.clear') }}</a>
        @endif
    </form>

    @if ($licences->isEmpty())
        <p class="card text-gray-600">{{ __($search === '' && $type === '' ? 'seller_licences.review.none' : 'ui.no_match') }}</p>
    @else
        <div class="card overflow-x-auto p-0">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('seller_licences.fields.licence_type') }}</th>
                        <th>{{ __('sellers.fields.business_id') }}</th>
                        <th>{{ __('seller_licences.fields.outlet_id') }}</th>
                        <th>{{ __('seller_licences.fields.number') }}</th>
                        <th>{{ __('seller_licences.fields.expires_on') }}</th>
                        <th class="text-right">{{ __('ui.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($licences as $licence)
                        <tr>
                            <td>{{ $licence->typeLabel() }}</td>
                            <td>{{ $licence->business?->name ?? '—' }}</td>
                            <td>{{ $licence->premisesLabel() }}</td>
                            <td>{{ $licence->maskedNumber() }}</td>
                            <td>{{ Display::date($licence->expires_on) }}</td>
                            <td class="text-right whitespace-nowrap"><a href="{{ route('admin.seller_licences.show', $licence) }}" class="btn-link !text-indigo-700">{{ __('ui.view') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $licences->links() }}</div>
    @endif
</x-layouts.admin>
