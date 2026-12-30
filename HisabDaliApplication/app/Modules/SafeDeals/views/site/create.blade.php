{{-- M80.18 Ask for a safe deal: what it is, what it costs, one box to read. Needs $ad, $box, $key. Added by hand (batch 48). --}}
<x-layouts.market :title="__('safe_deals.title')" active="ads" :sample="false">
    <div class="mx-auto max-w-2xl space-y-4">
        <a href="{{ route('ads.show', $ad->slug) }}" class="text-sm font-medium text-violet-700 hover:underline">← {{ $ad->title }}</a>
        <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h1 class="text-xl font-bold text-gray-900">{{ __('safe_deals.title') }}</h1>
            @error('deal')<p class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@enderror
            @include('safe_deals::partials.sums', ['price' => $box['price'], 'fee' => $box['fee'], 'by' => App\Modules\SafeDeals\Support\SafeDealSettings::get('fee_by')])
            @include('safe_deals::partials.rules')
            <form method="POST" action="{{ route('account.safe_deals.store', $ad->getKey()) }}" class="space-y-3" novalidate>
                @csrf
                <input type="hidden" name="form_key" value="{{ $key }}">
                <x-form.textarea name="words" :label="__('safe_deals.fields.buyer_words')" :help="__('safe_deals.help.buyer_words')" maxlength="500" rows="2" />
                <x-form.checkbox name="read" :label="__('safe_deals.fields.read')" />
                <button type="submit" class="btn-primary h-11 w-full justify-center">{{ __('safe_deals.buttons.ask') }}</button>
                <p class="text-xs text-gray-600">{{ __('safe_deals.help.ask') }}</p>
            </form>
        </section>
    </div>
</x-layouts.market>
