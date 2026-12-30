{{-- M82.02 The kitchen (/panel/rest_kitchen): slips as big cards, the oldest first. No price and no name of a guest. The script reads the same page again and puts the new cards in. Needs $slips, $pace, $seconds. Added by hand (batch 46). --}}
@php use App\Modules\RestOrders\Support\Floor; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('rest_kitchen.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('rest_kitchen.title') }}</h1><div class="flex gap-2">@if (Access::allows('service.restaurant.menu.view') && Route::has('panel.rest_menu.index'))<a href="{{ route('panel.rest_menu.index') }}" class="btn-secondary !py-3">{{ __('rest_kitchen.out_today') }}</a>@endif<a href="{{ route('panel.rest_kitchen.index') }}" class="btn-secondary !py-3">{{ __('rest_kitchen.again') }}</a></div></div>
    <div id="rest-kitchen" aria-live="polite">
        @error('form')<p class="error mb-2">{{ $message }}</p>@enderror
        @if ($slips->isEmpty())<p class="card max-w-2xl text-lg">{{ __('rest_kitchen.none') }}</p>
        @else<ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">@foreach ($slips as $slip)
            <li @class(['flex flex-col rounded-xl border-2 bg-white p-4 shadow-sm', 'border-rose-400' => $slip->kind === 'cancel', 'border-amber-400' => $slip->kind === 'change' || $slip->state === 'cooking', 'border-emerald-600' => $slip->state === 'ready', 'border-gray-300' => $slip->isFood() && $slip->state === 'waiting'])>
                <div class="flex items-start justify-between gap-2"><p class="text-2xl font-bold">{{ $slip->order->place() }}</p><p class="shrink-0 text-lg font-semibold">{{ Floor::since($slip->made_at) }}</p></div>
                <p class="text-sm text-gray-600">{{ __('rest_kitchen.slip', ['no' => $slip->noText()]) }} · <span @class(['font-bold text-rose-700' => $slip->kind === 'cancel', 'font-bold text-amber-800' => $slip->kind === 'change'])>{{ $slip->isFood() ? __('rest_kitchen.states.'.$slip->state) : __('rest_kitchen.kinds.'.$slip->kind) }}</span></p>
                <ul class="my-3 flex-1 space-y-2 text-xl">@foreach ($slip->lines as $line)<li><span @class(['line-through text-gray-500' => $slip->kind === 'cancel' || $line->left() === 0])><span class="font-bold">{{ Display::number($line->left() ?: $line->qty) }}</span> × {{ $line->name }}</span>
                    @if ($slip->kind === 'cancel')<span class="font-bold text-rose-700"> {{ __('rest_kitchen.kinds.cancel') }}</span>@elseif ($line->qty_off > 0)<span class="block text-base text-rose-700">{{ __('rest_kitchen.off', ['n' => Display::number($line->qty_off)]) }}</span>@endif
                    @if ($slip->kind === 'change')<span class="block font-medium text-amber-900">{{ $line->note ? __('rest_kitchen.changed_to').': '.$line->note : __('rest_kitchen.no_words') }}</span>@elseif ($line->note)<span class="block font-medium text-amber-900">{{ $line->note }}</span>@endif</li>@endforeach</ul>
                <div class="flex gap-2">
                    @php $next = ! $slip->isFood() ? ['served' => 'seen'] : ['waiting' => ['cooking' => 'cooking', 'ready' => 'ready'], 'cooking' => ['ready' => 'ready'], 'ready' => ['served' => 'served']][$slip->state]; $back = ['cooking' => 'waiting', 'ready' => 'cooking'][$slip->state] ?? null; @endphp
                    @foreach ($next as $to => $word)<form method="POST" action="{{ route('panel.rest_kitchen.to', $slip) }}" class="flex-1">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="{{ $loop->first ? 'btn-primary' : 'btn-secondary' }} w-full !py-4 text-lg">{{ __('rest_kitchen.to.'.$word) }}</button></form>@endforeach
                </div>
                <div class="mt-2 flex justify-between text-sm">@if ($back)<form method="POST" action="{{ route('panel.rest_kitchen.to', $slip) }}">@csrf<input type="hidden" name="to" value="{{ $back }}"><button type="submit" class="btn-link !px-0">{{ __('rest_kitchen.to.back') }}</button></form>@else<span></span>@endif<a href="{{ route('panel.rest_kitchen.print', $slip) }}" class="btn-link">{{ __('rest_kitchen.print') }}</a></div>
            </li>@endforeach</ul>@endif
        <p class="mt-4 text-sm text-gray-600">{{ $pace['minutes'] === null ? __('rest_kitchen.pace_none') : __('rest_kitchen.pace', ['m' => Display::number($pace['minutes']), 'n' => Display::number($pace['n'])]) }}</p>
    </div>
    <p id="rest-kitchen-says" class="text-xs text-gray-500" hidden>{{ __('rest_kitchen.by_itself', ['n' => Display::number($seconds)]) }}</p>
    <script>
        (() => {
            const box = document.getElementById('rest-kitchen');
            document.getElementById('rest-kitchen-says').hidden = false;
            const read = async () => {
                // Nobody looks, or a button is being pressed right now.
                if (document.hidden || box.querySelector('button:active')) return;
                try {
                    const page = await fetch(@js(route('panel.rest_kitchen.index')), {credentials: 'same-origin', headers: {Accept: 'text/html'}});
                    if (!page.ok) return;
                    const fresh = new DOMParser().parseFromString(await page.text(), 'text/html').getElementById('rest-kitchen');
                    if (fresh) box.replaceChildren(...fresh.childNodes);
                } catch (e) { /* no line for a moment: the next round tries again */ }
            };
            setInterval(read, {{ $seconds * 1000 }});
            document.addEventListener('visibilitychange', read);
        })();
    </script>
</x-layouts.panel>
