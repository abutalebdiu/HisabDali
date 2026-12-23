{{--
    M10.03 The person's side of party links (/account/party-links): the
    PG-A59 sections "যেসব ব্যবসা আমাকে যুক্ত করতে চায়" (requests for their
    own verified number, MSG-M10.03-03 and the accept notice -04), "ব্যবসার
    উত্তরের অপেক্ষায়" and "যুক্ত ব্যবসা" (statement when allowed, end).
    Written by hand (batch 8), in the style of the account pages.
--}}
@php
    use App\Modules\Parties\Support\PartyLinks;
    use App\Support\Display;
@endphp

<x-layouts.site :title="__('party_links.mine.title')">
    @include('site.partials.page-head', ['heading' => __('party_links.mine.title'), 'intro' => __('party_links.mine.intro'), 'parent' => Route::has('account.home') ? [__('party_links.mine.back'), route('account.home')] : null])

    <section class="mx-auto max-w-4xl px-4 py-8 space-y-5">
        @if (session('error'))
            <p class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">{{ session('error') }}</p>
        @endif

        @unless ($verified)
            <p class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="status">{{ __('party_links.mine.not_verified') }}</p>
        @endunless

        <div class="card">
            <h2 class="text-lg font-semibold text-gray-900">{{ __('party_links.mine.requests') }}</h2>
            @forelse ($lists['requests'] as $link)
                @php $biz = $link->business?->name ?? ''; @endphp
                <div class="mt-4 rounded-xl border border-gray-200 p-4">
                    <p class="font-medium">{{ __('party_links.msg.request_received', ['business' => $biz, 'district' => $link->business ? PartyLinks::districtName($link->business) : '', 'party_name' => $link->party?->name]) }}</p>
                    <p class="mt-2 text-sm text-gray-600">{{ __('party_links.msg.accept_notice', ['business' => $biz]) }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ __('party_links.mine.until', ['date' => Display::date($link->expires_at->timezone('Asia/Dhaka'))]) }}</p>
                    <div class="mt-3 flex gap-2">
                        <form method="POST" action="{{ route('account.party_links.accept', $link->id) }}">@csrf<button type="submit" class="btn-primary">{{ __('party_links.mine.agree') }}</button></form>
                        <form method="POST" action="{{ route('account.party_links.refuse', $link->id) }}">@csrf<button type="submit" class="btn-secondary">{{ __('party_links.mine.refuse') }}</button></form>
                    </div>
                </div>
            @empty
                <p class="mt-2 text-sm text-gray-600">{{ __('party_links.mine.no_requests') }}</p>
            @endforelse
        </div>

        @if ($lists['waiting']->isNotEmpty())
            <div class="card">
                <h2 class="text-lg font-semibold text-gray-900">{{ __('party_links.mine.waiting') }}</h2>
                <ul class="mt-2 divide-y text-sm">
                    @foreach ($lists['waiting'] as $link)
                        <li class="py-2">{{ $link->business?->name }} · {{ __('party_links.mine.waiting_line') }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card">
            <h2 class="text-lg font-semibold text-gray-900">{{ __('party_links.mine.linked') }}</h2>
            @forelse ($lists['linked'] as $link)
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-gray-200 p-3 text-sm">
                    <span class="font-medium">{{ $link->business?->name }}@if (PartyLinks::paused($link, $user))<span class="mt-1 block font-normal text-amber-900">{{ __('party_links.mine.paused') }}</span>@endif</span>
                    <span class="flex gap-2">
                        @if ($link->allow_statement && ! PartyLinks::paused($link, $user))
                            <a href="{{ route('account.party_links.statement', $link->id) }}" class="btn-secondary">{{ __('party_links.mine.view_account') }}</a>
                        @endif
                        <form method="POST" action="{{ route('account.party_links.end', $link->id) }}" onsubmit="return confirm(@js(__('party_links.mine.end_confirm', ['business' => $link->business?->name])))">
                            @csrf
                            <button type="submit" class="btn-link !text-red-700">{{ __('party_links.end') }}</button>
                        </form>
                    </span>
                </div>
            @empty
                <p class="mt-2 text-sm text-gray-600">{{ __('party_links.mine.no_links') }}</p>
            @endforelse
        </div>
    </section>
</x-layouts.site>
