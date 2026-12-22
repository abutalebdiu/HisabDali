{{-- M21 What sellers offer now (/admin/promotions). Needs $rows, $tab, $counts, $search, $sellers (id => name), $figures. Added by hand (batch 18). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.admin :title="__('shop_offer.admin.title')">
    <h1 class="text-xl font-semibold">{{ __('shop_offer.admin.title') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('shop_offer.admin.intro') }}</p>
    @include('shop_offers::admin.tabs', ['here' => 'all'])
    @include('sellers::partials.status_tabs', ['route' => 'admin.promotions.index', 'statuses' => __('shop_offer.admin.lists'), 'status' => $tab, 'counts' => $counts, 'keep' => ['q' => $search]])
    <form method="GET" action="{{ route('admin.promotions.index') }}" class="mb-4 flex flex-wrap gap-2" role="search">
        <input type="hidden" name="status" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('shop_offer.admin.search') }}" class="input max-w-sm" aria-label="{{ __('ui.search') }}">
        <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
    </form>
    @error('reason')<p class="mb-4 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
    @if ($rows->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('shop_offer.admin.empty') : __('ui.no_match') }}</p>
    @else
        <ul class="space-y-3">
            @foreach ($rows as $row)
                @php $f = $figures[(string) $row->id] ?? null; @endphp
                <li class="card text-sm">
                    <p class="font-medium">{{ $tab === 'coupons' ? $row->code.' · ' : '' }}{{ $row->name }} <span class="font-normal text-gray-600">({{ $sellers[$row->business_id] ?? '—' }})</span></p>
                    <p class="text-gray-600">{{ $row->offLabel() }} · {{ Display::date($row->starts_on) }} – {{ Display::date($row->ends_on) }}</p>
                    <p class="text-gray-600">{{ __('shop_offer.figures', ['orders' => Display::number($f['orders'] ?? 0), 'sold' => Money::show($f['sold_paisa'] ?? 0), 'off' => Money::show($f['off_paisa'] ?? 0)]) }}</p>
                    @allowed('admin.promotion.update')
                    <details class="mt-2"><summary class="cursor-pointer text-red-700">{{ __('shop_offer.stop') }}</summary>
                        <form method="POST" action="{{ route($tab === 'coupons' ? 'admin.promotions.coupon.stop' : 'admin.promotions.offer.stop', $row->id) }}" class="mt-2 flex flex-wrap items-end gap-2">
                            @csrf
                            <label class="min-w-0 flex-1"><span class="label">{{ __('shop_offer.reason') }}</span><input type="text" name="reason" maxlength="300" class="input" required></label>
                            <button type="submit" class="btn-danger">{{ __('shop_offer.stop') }}</button>
                        </form>
                    </details>
                    @endallowed
                </li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</x-layouts.admin>
