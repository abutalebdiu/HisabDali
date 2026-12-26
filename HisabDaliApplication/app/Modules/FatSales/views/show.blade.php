{{-- M59.04 One sale with all its animals: price, booking money, paid, still to pay, costs; handing over, receipt, text for the buyer, taking it back. Needs $key, $sales, $first, $party, $sums, $used, $undone, $owes, $message, $mayUndo, $maySell, $mayTake, $today. Added by hand (batch 36). --}}
@php use App\Modules\FatSales\Support\FatSaleWords; use App\Modules\Ledger\Support\Money; use App\Support\Display; $trade = $first->trade; @endphp
<x-layouts.panel :title="__('fat_sales.one')">
    <a href="{{ route('panel.fat_sales.index') }}" class="btn-link !px-0">← {{ __('fat_sales.title') }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ __('fat_sales.one') }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ implode(' · ', array_filter([Display::date($trade->done_on), FatSaleWords::place($first), $party?->name])) }}</p>
    @if ($undone)<p class="card mb-4 max-w-2xl text-red-700" role="status">{{ __('fat_sales.is_undone', ['why' => $trade->undo_reason]) }}</p>@endif
    <section class="card mb-4 max-w-2xl">
        <ul class="divide-y divide-gray-100">
            @foreach ($sales as $s)
                <li class="py-2.5"><div class="flex justify-between gap-3"><span><a class="font-medium underline decoration-gray-300" href="{{ route('panel.fat_cattle.show', $s->trade->unitRow) }}">{{ $s->trade->unitRow->asset->name }}</a>@if (! $undone && $s->trade->isUndone()) <span class="text-xs text-red-700">{{ __('fat_sales.one_undone') }}</span>@endif @if (($k = FatSaleWords::kilos($s)) !== '')<span class="block text-sm text-gray-600">{{ $k }}</span>@endif</span><span class="font-semibold">{{ Money::show($s->trade->total_paisa) }}</span></div>
                    @if ($s->trade->wait_until)<p class="text-xs text-amber-900">{{ __('fat_sales.waited', ['day' => Display::date($s->trade->wait_until), 'why' => $s->trade->wait_reason]) }}</p>@endif
                    @if ($s->stays())
                        <p class="text-sm text-amber-900">{{ __('fat_sales.stay.until', ['day' => Display::date($s->keep_until)]) }}@if ($s->keep_words) · {{ $s->keep_words }}@endif</p>
                        @if ($maySell)<form method="POST" action="{{ route('panel.fat_sales.hand', $s) }}" class="mt-1 flex flex-wrap items-end gap-2" novalidate>@csrf<x-form.date name="handed_on" :id="'handed_'.$s->getKey()" :label="__('fat_sales.fields.handed_on')" :value="$today" :max="$today" /><button type="submit" class="btn-secondary">{{ __('fat_sales.hand') }}</button></form>@endif
                    @elseif ($s->keep_until && $s->handed_on)<p class="text-sm text-gray-600">{{ __('fat_sales.stay.handed', ['day' => Display::date($s->handed_on)]) }}</p>@endif</li>
            @endforeach
        </ul>
        <dl class="mt-2 space-y-1 border-t border-gray-200 pt-3 text-sm">
            <div class="flex justify-between"><dt>{{ __('fat_sales.columns.price') }}</dt><dd class="font-semibold">{{ Money::show($sums['price']) }}</dd></div>
            @foreach (['advance', 'paid'] as $k)@if ($sums[$k] > 0)<div class="flex justify-between"><dt>{{ __('fat_sales.columns.'.$k) }}</dt><dd>− {{ Money::show($sums[$k]) }}</dd></div>@endif @endforeach
            <div class="flex justify-between text-base"><dt>{{ __('fat_sales.still') }}</dt><dd class="font-semibold">{{ Money::show($sums['due']) }}</dd></div>
            @foreach (['toll', 'broker', 'transport'] as $k)@if ($sums[$k] > 0)<div class="flex justify-between text-gray-600"><dt>{{ __('fat_sales.fields.'.$k) }}</dt><dd>{{ Money::show($sums[$k]) }}</dd></div>@endif @endforeach
        </dl>
        @if (! $undone && $party && $owes > 0)<p class="mt-2 text-sm">{{ __('fat_sales.owes_now', ['who' => $party->name, 'sum' => Money::show($owes)]) }} @if ($mayTake)<a class="underline" href="{{ route('panel.collections.create', ['party' => $party->getKey()]) }}">{{ __('fat_sales.take') }}</a>@endif</p>@endif
        @if ($trade->note)<p class="mt-2 text-sm text-gray-700">{{ $trade->note }}</p>@endif
    </section>
    <p class="mb-4"><a class="btn-secondary" href="{{ route('panel.fat_sales.receipt', $key) }}" target="_blank" rel="noopener">{{ __('fat_sales.receipt.open') }}</a></p>
    @unless ($undone)
        <section class="card mb-4 max-w-2xl" data-copy><label for="message" class="font-semibold">{{ __('fat_sales.message.title') }}</label>
            <textarea id="message" rows="7" readonly class="input mt-2 text-sm">{{ $message }}</textarea><button type="button" hidden class="btn-secondary mt-2" data-done="{{ __('fat_sales.message.copied') }}">{{ __('fat_sales.message.copy') }}</button></section>
        <script>
            (() => {
                const box = document.querySelector('[data-copy]'), button = box?.querySelector('button');
                if (!button || !navigator.clipboard) return;
                button.hidden = false;
                button.addEventListener('click', () => navigator.clipboard.writeText(box.querySelector('textarea').value).then(() => { button.textContent = button.dataset.done; }));
            })();
        </script>
        @if ($mayUndo)
            <details class="card max-w-2xl" @if ($errors->has('reason')) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('fat_sales.undo') }}</summary>
                <form method="POST" action="{{ route('panel.fat_sales.undo', $key) }}" class="mt-3 space-y-3" novalidate>@csrf<x-form.textarea name="reason" :label="__('fat_sales.fields.reason')" required maxlength="200" :help="__('fat_sales.help.undo')" /><button type="submit" class="btn-danger">{{ __('fat_sales.undo') }}</button></form></details>
        @endif
    @endunless
</x-layouts.panel>
