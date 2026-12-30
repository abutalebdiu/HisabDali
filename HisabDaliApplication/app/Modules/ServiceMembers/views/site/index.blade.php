{{--
    M81.16 "সেবার সদস্যপদ" (/account/service_membership): the one that runs
    with what it saved, what a membership costs and gives, and the own ones.
    Needs $now, $saved, $rows, $why (MemberOrders::whyNot), $gives, $price,
    $months, $providers, $fee, $last, $offices (those this person manages). Added by hand (batch 48).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceMembers\Models\ServiceMembership as M; use App\Support\Display;
    $box = 'rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; $sold = $why !== 'not_sold';
@endphp
<x-layouts.site :title="__('service_members.title')">
    @include('site.partials.page-head', ['heading' => __('service_members.title'), 'parent' => [__('service_booking.mine'), route('account.bookings')]])
    <section class="mx-auto max-w-3xl space-y-5 px-4 py-8">
        @foreach (['buy', 'seen', 'state'] as $field)@error($field)<p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror @endforeach

        @if ($now)
            <section class="{{ $box }}">
                <h2 class="font-semibold text-gray-900">{{ __('service_members.page.you_are') }}</h2>
                <p class="mt-1 text-sm text-gray-700">{{ __('service_members.stage_note.running', ['from' => M::day($now->starts_on), 'until' => M::day($now->lastDay())]) }} {{ __('service_members.page.never_itself') }}</p>
                <p class="mt-3"><a href="{{ route('account.service_membership.show', $now) }}" class="font-medium text-emerald-700 hover:underline">{{ __('service_members.page.see') }}</a></p>
            </section>
            @include('service_members::partials.saved', ['membership' => $now])
        @endif

        @if (! $sold)
            @unless ($now)<p class="rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center text-gray-600">{{ __('service_members.errors.not_sold') }}</p>@endunless
        @else
            <section class="{{ $box }}" id="buy">
                <h2 class="text-lg font-bold text-gray-900">{{ __($last ? 'service_members.page.again' : 'service_members.page.buy') }}</h2>
                <p class="mt-1 text-2xl font-bold text-gray-900">{{ Money::show($price) }} <span class="text-base font-normal text-gray-600">{{ __('service_members.page.for_months', ['months' => Display::number($months)]) }}</span></p>
                <h3 class="mt-4 text-sm font-semibold text-gray-900">{{ __('service_members.page.gives') }}</h3>
                <ul class="mt-2 space-y-2 text-sm">
                    @foreach ($gives as $what)
                        <li class="rounded-xl bg-gray-50 p-3"><span class="font-medium text-gray-900">{{ __('service_members.gives.'.$what.'.title') }}</span><span class="block text-gray-700">{{ __('service_members.gives.'.$what.'.text', ['fee' => Money::show($fee), 'count' => Display::number($providers)]) }}</span></li>
                    @endforeach
                </ul>
                <h3 class="mt-4 text-sm font-semibold text-gray-900">{{ __('service_members.page.know') }}</h3>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm text-gray-700">
                    @foreach (__('service_members.terms') as $line)<li>{{ $line }}</li>@endforeach
                    @if ($last && $why === null)<li>{{ __('service_members.page.starts', ['date' => Display::date($last->lastDay()->addDay())]) }}</li>@endif
                </ul>
                @if ($why === null || ($why === 'ahead' && $offices !== []))
                    <form method="POST" action="{{ route('account.service_membership.store') }}" class="mt-4">
                        @csrf
                        <input type="hidden" name="seen" value="{{ $price }}">
                        @if ($offices !== [])<div class="mb-4 max-w-sm"><x-form.select name="office" :label="__('service_members.page.for_whom')" value="me" :options="['me' => __('service_members.page.for_me')] + $offices" /></div>@endif
                        <button type="submit" class="btn-primary h-12 w-full text-base sm:w-auto">{{ __('service_members.page.take') }}</button>
                        <p class="help">{{ __('service_members.page.take_help') }}</p>
                    </form>
                @else
                    <p class="mt-4 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_members.errors.'.$why) }}</p>
                @endif
            </section>
        @endif

        @if ($rows->isNotEmpty())
            <section class="{{ $box }}">
                <h2 class="font-semibold text-gray-900">{{ __('service_members.page.mine') }}</h2>
                <ul class="mt-2 divide-y divide-gray-100 text-sm">
                    @foreach ($rows as $order)
                        <li><a href="{{ route('account.service_membership.show', $order) }}" class="flex flex-wrap items-center justify-between gap-2 py-3 hover:text-emerald-700">
                            <span><span class="font-mono">{{ $order->number }}</span>@if ($order->service_office_id) · {{ $offices[$order->service_office_id] ?? __('service_members.admin.office') }}@endif @if ($order->isPaid())<span class="block text-xs text-gray-600">{{ M::day($order->starts_on) }} – {{ M::day($order->lastDay()->max($order->starts_on)) }}</span>@endif</span>
                            <span class="flex items-center gap-2">{{ $order->totalText() }} @include('service_members::partials.stage')</span>
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </section>
</x-layouts.site>
