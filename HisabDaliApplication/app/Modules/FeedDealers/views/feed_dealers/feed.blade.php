{{-- M57.06 Bags on credit: into the store, or straight to a flock. One page without javascript; the script only shows the sum. Needs $dealer, $party, $to, $items, $flocks, $goods, $bagKg, $formKey. Added by hand (batch 35). --}}
@php use App\Modules\Ledger\Support\Money; $today = now('Asia/Dhaka')->toDateString(); $flocksOpen = in_array('flock', $to, true) && $flocks !== []; $ways = array_values(array_filter($to, fn ($w) => $w !== 'flock' || $flocksOpen)); @endphp
<x-layouts.panel :title="__('feed_dealers.buttons.feed')">
    <a href="{{ route('panel.feed_dealers.show', $party) }}" class="btn-link !px-0">← {{ $party->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('feed_dealers.buttons.feed') }}: {{ $party->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ __('feed_dealers.feed.owed', ['sum' => Money::show(max(0, $goods))]) }}@if ($dealer->credit_limit_paisa) · {{ __('feed_dealers.fields.credit_limit') }}: {{ Money::show($dealer->credit_limit_paisa) }}@endif</p>
    @if ($ways === [])
        <p class="card max-w-2xl text-gray-600">{{ __('feed_dealers.errors.flock') }}</p>
    @else
        <form method="POST" action="{{ route('panel.feed_dealers.feed.store', $party) }}" class="max-w-2xl space-y-4" novalidate data-feed>
            @csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
            @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
            <fieldset class="card space-y-2"><legend class="float-left mb-1 w-full font-semibold">{{ __('feed_dealers.feed.fields.to') }}</legend>
                @foreach ($ways as $way)<label class="clear-both flex items-start gap-2 text-sm"><input type="radio" name="to" value="{{ $way }}" class="mt-0.5 h-5 w-5" @checked(old('to', $ways[0]) === $way)> <span>{{ __('feed_dealers.feed.to.'.$way) }}<span class="block text-xs text-gray-600">{{ __('feed_dealers.feed.to_help.'.$way) }}</span></span></label>@endforeach
                @error('to')<p class="error">{{ $message }}</p>@enderror
                @if ($flocksOpen)<x-form.select name="batch_id" :label="__('feed_dealers.feed.fields.batch_id')" :options="$flocks" :value="count($flocks) === 1 ? array_key_first($flocks) : null" />@endif
            </fieldset>
            <section class="card space-y-3">
                <div class="flex flex-wrap gap-2 text-sm">@foreach (['feed', 'medicine'] as $kind)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="kind" value="{{ $kind }}" class="h-5 w-5" @checked(old('kind', 'feed') === $kind)> {{ __('feed_dealers.feed.kinds.'.$kind) }}</label>@endforeach</div>
                @error('kind')<p class="error">{{ $message }}</p>@enderror
                <div class="grid gap-3 sm:grid-cols-2">
                    @if ($items !== [])<x-form.select name="item_id" :label="__('feed_dealers.feed.fields.item_id')" :options="$items" />@endif
                    <x-form.text name="item_name" :label="__($items === [] ? 'feed_dealers.feed.fields.item_first' : 'feed_dealers.feed.fields.item_name')" maxlength="100" />
                    @if ($items === [])@error('item_id')<p class="error">{{ $message }}</p>@enderror @endif
                    <x-form.number name="bags" :label="__('feed_dealers.feed.fields.bags')" class="text-lg" required />
                    <x-form.number name="bag_kg" :label="__('feed_dealers.feed.fields.bag_kg')" :value="$bagKg" :help="__('feed_dealers.feed.bag_help')" />
                    <x-form.number name="rate" :label="__('feed_dealers.feed.fields.rate')" class="text-lg" required />
                    <x-form.date name="done_on" :label="__('feed_dealers.feed.fields.done_on')" :value="$today" :max="$today" required />
                </div>
                <p class="hidden font-semibold" data-total data-word="{{ __('feed_dealers.feed.total') }}" aria-live="polite"></p>
                <x-form.text name="note" :label="__('feed_dealers.feed.fields.note')" maxlength="300" />
            </section>
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
        </form>
        <script>
            (() => {
                const form = document.querySelector('[data-feed]'), out = form?.querySelector('[data-total]');
                if (!out) return;
                const n = (k) => parseFloat((form.querySelector('[name="' + k + '"]')?.value || '').replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/[,\s]/g, '')) || 0;
                const show = () => {
                    const sum = n('bags') * n('rate');
                    out.classList.toggle('hidden', sum <= 0);
                    out.textContent = out.dataset.word + ': ৳' + sum.toLocaleString(document.documentElement.lang === 'en' ? 'en-IN' : 'bn-BD', {maximumFractionDigits: 2});
                };
                form.addEventListener('input', show); show();
            })();
        </script>
    @endif
</x-layouts.panel>
