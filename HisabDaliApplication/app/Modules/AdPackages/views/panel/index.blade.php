{{--
    M80.12 The package of ads of a business (/panel/ad_package): what runs now, packages side by side with the price for 1, 3, 6
    and 12 months, and what was ordered. Needs $running, $until, $used, $onTop, $packages, $months, $why, $orders. Added by hand (batch 22).
--}}
@php use App\Modules\AdPackages\Models\AdPackageOrder; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('commerce.ads.package.buy'); @endphp
<x-layouts.panel :title="__('ad_package.title')">
    <h1 class="text-xl font-semibold">{{ __('ad_package.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('ad_package.intro') }}</p>
    @include('ad_packages::panel.nav', ['active' => 'index'])
    @foreach (['package', 'pick', 'months', 'seen'] as $field)@error($field)<p class="alert-error mb-4" role="alert">{{ $message }}</p>@break @enderror @endforeach

    @if ($running)
        <section class="card mb-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-sm text-gray-500">{{ __('ad_package.now') }}</p>
                    <h2 class="text-lg font-semibold">{{ $running->label() }}</h2>
                    <p class="text-sm text-gray-700">{{ __('ad_package.until', ['date' => AdPackageOrder::day($running->ends_at)]) }}@if ($until?->gt($running->ends_at)) {{ __('ad_package.paid_until', ['date' => AdPackageOrder::day($until)]) }}@endif</p>
                </div>
                <a href="{{ route('panel.ad_package.ads') }}" class="btn-secondary">{{ __('ad_package.nav.ads') }}</a>
            </div>
            <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:max-w-md">
                @if ($running->ads_more > 0)<div class="rounded-lg bg-gray-50 p-3"><dt class="text-gray-500">{{ __('ad_package.places') }}</dt><dd class="text-lg font-semibold">{{ __('ad_package.of', ['used' => Display::number(min($used, $running->ads_more)), 'all' => Display::number($running->ads_more)]) }}</dd></div>@endif
                @if ($running->top_count > 0)<div class="rounded-lg bg-gray-50 p-3"><dt class="text-gray-500">{{ __('ad_package.tops') }}</dt><dd class="text-lg font-semibold">{{ __('ad_package.of', ['used' => Display::number(min($onTop, $running->top_count)), 'all' => Display::number($running->top_count)]) }}</dd></div>@endif
            </dl>
            <div class="mt-3">@include('ad_packages::partials.points', ['of' => $running])</div>
        </section>
    @elseif ($orders->isEmpty())
        <p class="card mb-4 text-sm text-gray-700">{{ __('ad_package.none') }}</p>
    @endif

    @if ($packages->isEmpty())
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_package.off') }}</p>
    @elseif ($why !== null)
        <p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('ad_package.errors.'.$why) }}</p>
    @else
        <h2 class="mb-1 font-semibold">{{ __($until ? 'ad_package.more_title' : 'ad_package.buy_title') }}</h2>
        @if ($until)<p class="mb-3 text-sm text-gray-600">{{ __('ad_package.after', ['date' => AdPackageOrder::day($until)]) }}</p>@endif
        <div class="mb-4 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($packages as $package)
                <section @class(['card flex flex-col', 'ring-1 ring-emerald-300' => $running?->ad_package_id === $package->id])>
                    <h3 class="text-lg font-semibold">{{ $package->label() }}</h3>
                    <p class="text-sm"><strong class="text-xl">{{ $package->priceLabel() }}</strong> {{ __('ad_package.a_month') }}</p>
                    @if ($package->words() !== '')<p class="mt-1 text-sm text-gray-600">{{ $package->words() }}</p>@endif
                    <div class="mb-4 mt-3">@include('ad_packages::partials.points', ['of' => $package])</div>
                    @if ($may)
                        <form method="POST" action="{{ route('panel.ad_package.store') }}" class="mt-auto grid grid-cols-2 gap-2">
                            @csrf
                            @foreach ($months as $n)
                                <button type="submit" name="pick" value="{{ $package->id }}:{{ $n }}:{{ $package->price_paisa * $n }}" class="btn-secondary h-auto flex-col justify-center py-2"><span class="block text-xs text-gray-600">{{ AdPackageOrder::monthsText($n) }}</span><span class="block font-semibold">{{ $package->priceLabel($n) }}</span></button>
                            @endforeach
                        </form>
                    @endif
                </section>
            @endforeach
        </div>
        @unless ($may)<p class="mb-4 text-sm text-gray-600">{{ __('ad_package.ask_owner') }}</p>@endunless
        <section class="card mb-4 border-amber-200 bg-amber-50 text-sm text-amber-950">
            <h2 class="font-semibold">{{ __('ad_boosts.terms.title') }}</h2>
            <ul class="mt-2 list-disc space-y-1 pl-5">@foreach (__('ad_package.terms') as $line)<li>{{ $line }}</li>@endforeach</ul>
        </section>
    @endif

    @if ($orders->isNotEmpty())
        <section class="card">
            <h2 class="mb-2 font-semibold">{{ __('ad_package.orders') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($orders as $order)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a href="{{ route('panel.ad_package.order', $order) }}" class="min-w-0"><span class="font-medium text-gray-900 hover:underline">{{ $order->what() }}</span> <span class="block text-xs text-gray-500"><span class="font-mono">{{ $order->number }}</span> · {{ AdPackageOrder::day($order->created_at) }}@if ($order->starts_at) · {{ AdPackageOrder::day($order->starts_at) }} – {{ AdPackageOrder::day($order->ends_at) }}@endif</span></a>
                        <span class="flex items-center gap-2">{{ $order->totalText() }} @include('ad_packages::partials.stage')</span>
                    </li>
                @endforeach
            </ul>
            @if ($orders->hasPages())<div class="mt-3">{{ $orders->links() }}</div>@endif
        </section>
    @endif
</x-layouts.panel>
