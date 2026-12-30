{{-- M80.18 My safe deals (/account/safe_deals). Needs $deals, $me, $open. Added by hand (batch 48). --}}
@php use App\Modules\AdChats\Support\AdOffers; use App\Modules\SafeDeals\Models\SafeDeal; use App\Support\Display; @endphp
<x-layouts.market :title="__('safe_deals.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-3xl space-y-4">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('safe_deals.title') }}</h1>
        <p class="text-sm text-gray-600">{{ __('safe_deals.short') }}@unless ($open) {{ __('safe_deals.shut_note') }}@endunless</p>
        <p class="text-sm"><a href="{{ route('account.safe_deals.account') }}" class="font-medium text-violet-700 underline">{{ __('safe_deals.account.title') }}</a></p>
        @forelse ($deals as $deal)
            @php $side = $deal->sideOf($me); @endphp
            <a href="{{ route('account.safe_deals.show', $deal->number) }}" class="block rounded-2xl border border-gray-200 bg-white p-4 text-sm shadow-sm hover:border-violet-300">
                <span class="flex flex-wrap items-center justify-between gap-2"><span class="font-semibold text-gray-900">{{ $deal->ad_title }}</span><span class="font-semibold text-emerald-700">{{ AdOffers::taka($deal->price_paisa) }}</span></span>
                <span class="mt-1 block text-gray-600">{{ __('safe_deals.as.'.$side, ['name' => $deal->nameOf(SafeDeal::other($side))]) }} · <span class="font-medium text-gray-900">{{ $deal->stateLabel() }}</span> · {{ Display::digits($deal->number) }}</span>
            </a>
        @empty
            <p class="rounded-2xl border border-gray-200 bg-white p-6 text-sm text-gray-600">{{ __('safe_deals.empty') }}</p>
        @endforelse
        {{ $deals->links() }}
    </div>
</x-layouts.market>
