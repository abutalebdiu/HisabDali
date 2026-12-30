{{--
    PG-P20 আমার অ্যাকাউন্ট / My account (website, after log-in). One place for
    a person who owns a business, works in one, buys, or all three: their
    businesses with a link to each panel, recent orders, saved addresses and
    quick links. Sample data in MS1a (App\Support\Site\SampleAccount).
--}}
@php use App\Support\Display; use App\Support\Site\Locations; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SiteContent; $typeIcons = collect(\App\Modules\BusinessTypes\Support\BusinessTypeCatalog::keys())->mapWithKeys(fn ($k) => [$k => \App\Modules\BusinessTypes\Support\BusinessTypeCatalog::guide($k)['icon']])->all(); @endphp

<x-layouts.site :title="__('account.home.title')">
    <section class="border-b border-gray-100 bg-gradient-to-b from-emerald-50 to-white">
        <div class="mx-auto max-w-6xl px-4 py-8 sm:py-10 flex flex-col gap-4 sm:flex-row sm:items-center">
            <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-emerald-600 text-xl font-bold text-white" aria-hidden="true">{{ mb_substr($person['name'], 0, 1) }}</span>
            <div class="min-w-0 flex-1">
                <h1 class="text-2xl font-bold text-gray-900 sm:text-3xl">{{ $person['name'] }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ Display::digits($person['mobile']) }} · {{ App\Support\Site\Upazilas::label($person['district'], $person['upazila']) }}, {{ C::t(Locations::district($person['district']) ?? ['bn' => '', 'en' => '']) }}</p>
            </div>
            <form method="POST" action="{{ route('logout') }}" class="shrink-0">
                @csrf
                <button type="submit" class="btn-secondary h-10 w-fit justify-center px-4">@include('site.partials.icon', ['name' => 'logout', 'class' => 'h-4 w-4']) {{ __('account.logout') }}</button>
            </form>
        </div>
    </section>

    <div class="mx-auto max-w-6xl px-4 py-8 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @include('notifications::partials.pinned')
            @if ($invites->isNotEmpty())
            <section class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 shadow-sm sm:p-6">
                <h2 class="text-lg font-bold text-gray-900">{{ __('account.invites.title') }}</h2>
                <ul class="mt-3 grid gap-3">
                    @foreach ($invites as $invite)
                        <li class="flex flex-wrap items-center gap-3 rounded-xl border border-emerald-100 bg-white p-4">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-gray-900">{{ __('account.invites.line', ['business' => $invite->business->name, 'role' => $invite->role?->optionLabel()]) }}</p>
                                <p class="text-xs text-gray-500">{{ __('account.invites.expires', ['date' => Display::date($invite->invite_expires_at)]) }}</p>
                            </div>
                            <form method="POST" action="{{ route('account.invites.decline', $invite->id) }}">@csrf<button class="btn-secondary h-10">{{ __('account.invites.decline') }}</button></form>
                            <form method="POST" action="{{ route('account.invites.accept', $invite->id) }}">@csrf<button class="btn-primary h-10">{{ __('account.invites.accept') }}</button></form>
                        </li>
                    @endforeach
                </ul>
            </section>
            @endif

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold text-gray-900">{{ __('account.home.businesses') }}</h2>
                    <a href="{{ route('register.setup') }}" class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('account.home.new_business') }}</a>
                </div>
                <ul class="mt-4 grid gap-3 sm:grid-cols-2">
                    @forelse ($businesses as $b)
                        <li class="flex flex-col rounded-xl border border-gray-200 p-4">
                            <div class="flex items-center gap-3">
                                @include('site.partials.icon-tile', ['emoji' => $typeIcons[$b['type']] ?? '🏪', 'size' => 'h-11 w-11'])
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-semibold text-gray-900">{{ C::t($b['name']) }}</p>
                                    <p class="text-xs text-gray-500">{{ __('account.home.roles.'.$b['role']) }} · {{ C::t($b['plan']) }}</p>
                                </div>
                            </div>
                            @if ($b['trial_days'])<p class="mt-3 rounded-lg bg-amber-50 px-3 py-1.5 text-xs text-amber-800">{{ __('account.home.trial_left', ['days' => Display::number($b['trial_days'])]) }}</p>@endif
                            <a href="{{ route('panel.home', isset($b['id']) ? ['business' => $b['id']] : []) }}" class="btn-primary mt-3 h-10 justify-center text-sm">{{ __('account.home.open_panel') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
                        </li>
                    @empty
                        <li class="rounded-xl border border-dashed border-gray-300 p-4 text-sm text-gray-600 sm:col-span-2">{{ __('account.home.no_business') }}</li>
                    @endforelse
                </ul>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-lg font-bold text-gray-900">{{ __('account.home.orders') }}</h2>
                    <a href="{{ route('account.orders') }}" class="inline-flex items-center gap-1 whitespace-nowrap text-sm font-medium text-emerald-700 hover:underline">{{ __('account.home.all_orders') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
                </div>
                <ul class="mt-2 divide-y divide-gray-100">
                    @foreach ($orders as $order)
                        @include('site.partials.order-row', ['order' => $order])
                    @endforeach
                </ul>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-bold text-gray-900">{{ __('account.home.addresses') }}</h2>
                <ul class="mt-3 space-y-3 text-sm">
                    @forelse (array_slice($addresses, 0, 3) as $a)
                        <li class="rounded-xl bg-gray-50 p-3">
                            <p class="font-medium text-gray-900">{{ C::t($a['label']) }} @if ($a['default'])<span class="ml-1 rounded-full bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">{{ __('account.home.default') }}</span>@endif</p>
                            <p class="mt-0.5 text-gray-600">{{ Display::digits($a['line']) }}, {{ App\Support\Site\Upazilas::label($a['district'], $a['upazila']) }}, {{ C::t(Locations::district($a['district'])) }}</p>
                        </li>
                    @empty
                        <li class="rounded-xl border border-dashed border-gray-300 p-3 text-gray-600">{{ __('addresses.empty') }}</li>
                    @endforelse
                </ul>
                <a href="{{ route($addresses === [] ? 'account.addresses.create' : 'account.addresses.index') }}" class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-emerald-700 hover:underline">{{ __($addresses === [] ? 'addresses.add' : 'addresses.manage') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</a>
            </section>

            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-bold text-gray-900">{{ __('account.home.quick') }}</h2>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    <li><a href="{{ route('shop.wishlist') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'heart', 'class' => 'h-5 w-5 text-rose-500']) <span class="flex-1">{{ __('account.home.saved') }}</span><span class="text-gray-500">{{ __('account.home.saved_count', ['count' => Display::number($saved)]) }}</span></a></li>
                    @php $newNotices = App\Modules\Notifications\Models\Notification::query()->visibleTo(auth()->user())->whereNull('business_id')->unread()->count(); @endphp
                    <li><a href="{{ route('account.notices') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'bell', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('my_notices.title') }}</span>@if ($newNotices > 0)<span class="rounded-full bg-emerald-600 px-2 text-xs font-semibold leading-5 text-white">{{ Display::number($newNotices) }}</span>@endif</a></li>
                    <li><a href="{{ route('account.reviews') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'sparkle', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('shop_review.mine.title') }}</span></a></li>
                    <li><a href="{{ route('account.ads') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'tag', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('market.mine.title') }}</span></a></li>
                    @include('ad_chats::partials.account_links')
                    @include('ad_searches::partials.account_links')
                    @include('ad_ratings::partials.account_links')
                    @include('service_bookings::partials.account_link')
                    @include('service_offices::partials.account_link')
                    @include('service_plans::partials.account_link')
                    @include('service_members::partials.account_link')
                    @include('identity_checks::partials.account_link')
                    @include('driver_ledger::partials.account_link')
                    <li><a href="{{ route('shop.order_status') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'truck', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('account.home.track') }}</span></a></li>
                    <li><a href="{{ route('account.offers.index') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'tag', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('price_offer.mine') }}</span></a></li>
                    @php $newChats = App\Modules\ShopChats\Support\ShopChats::unreadOfBuyer(auth()->user()); @endphp
                    <li><a href="{{ route('account.chats.index') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('shop_chat.mine') }}</span>@if ($newChats > 0)<span class="rounded-full bg-emerald-600 px-2 py-0.5 text-xs font-semibold text-white">{{ __('shop_chat.new_count', ['count' => Display::number($newChats)]) }}</span>@endif</a></li>
                    <li><a href="{{ route('account.messages.edit') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('order_messages.mine.link') }}</span></a></li>
                    <li><a href="{{ route('shop.index') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'bag', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('site.nav.shop') }}</span></a></li>
                    @includeIf('agents::partials.account_link')
                    <li><a href="{{ route('site.help') }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => 'chat', 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('account.home.help') }}</span></a></li>
                </ul>
                {{-- M01.03 / M01.04 (batch 8, added by hand): profile, my businesses and the combined summary, once their routes are loaded. --}}
                @if (Route::has('account.profile.edit'))
                    <ul class="mt-3 divide-y divide-gray-100 border-t border-gray-100 text-sm">
                        @foreach (['profile' => ['account.profile.edit', 'user'], 'businesses' => ['account.businesses.index', 'shop'], 'summary' => ['account.businesses.summary', 'chart']] as $key => [$route, $icon])
                            <li><a href="{{ route($route) }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => $icon, 'class' => 'h-5 w-5 text-emerald-600']) <span class="flex-1">{{ __('profile.links.'.$key) }}</span></a></li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-500">{{ __('account.home.profile_note') }}</p>
                @endif
            </section>

            {{-- Security pages (M01.05, M01.06, M26.04): devices, number change, consents, delete. --}}
            <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-bold text-gray-900">{{ __('devices.links.title') }}</h2>
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @foreach (['devices' => ['account.devices.index', 'phone'], 'mobile' => ['account.mobile.edit', 'call'], 'consents' => ['account.consents.index', 'shield'], 'delete' => ['account.deletion.show', 'trash']] as $key => [$route, $icon])
                        @if (Route::has($route))
                            <li><a href="{{ route($route) }}" class="flex items-center gap-3 py-2.5 text-gray-700 hover:text-emerald-700">@include('site.partials.icon', ['name' => $icon, 'class' => 'h-5 w-5 '.($key === 'delete' ? 'text-rose-500' : 'text-emerald-600')]) <span class="flex-1">{{ __('devices.links.'.$key) }}</span></a></li>
                        @endif
                    @endforeach
                </ul>
            </section>
        </aside>
    </div>
</x-layouts.site>
