{{-- M80.18 In the talk about an ad: the safe deal of the two, with a word against paying beside it. Needs $chat. Added by hand (batch 48). --}}
@php $deal = App\Modules\SafeDeals\Models\SafeDeal::query()->running()->where('ad_chat_id', $chat->getKey())->first(); @endphp
@if ($deal !== null)
    <section class="mt-5 rounded-xl border border-indigo-200 bg-indigo-50 p-4 text-sm">
        <p class="font-semibold text-indigo-950">{{ __('safe_deals.title') }}: {{ $deal->stateLabel() }}</p>
        <p class="mt-1 text-gray-800">{{ __('safe_deals.never') }}</p>
        <a href="{{ route('account.safe_deals.show', $deal->number) }}" class="mt-2 inline-block font-medium text-indigo-700 underline">{{ __('safe_deals.box.open') }}</a>
    </section>
@endif
