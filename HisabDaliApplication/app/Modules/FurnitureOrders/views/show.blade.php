{{-- M71.01 One quote or order: what to make, pictures, how far the work is, money (only for who sees it), what went into it, who worked on it, cost, what was changed. Needs what FurnitureOrderController::show gives; no price stands on the page without $see. Added by hand (batch 42). --}}
@php
    use App\Modules\FurnitureOrders\Support\FurnitureSettings; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $manage = Access::allows('commerce.furniture.order.manage'); $boss = Access::allows('commerce.furniture.money.manage'); $row = 'flex justify-between gap-3'; $quote = $order->isQuote(); $open = $order->isOpen(); $most = (int) FurnitureSettings::get('photos');
@endphp
<x-layouts.panel :title="$order->customer()">
    <a href="{{ route($quote || $order->ordered_on === null ? 'panel.furniture_orders.quotes' : 'panel.furniture_orders.index') }}" class="btn-link !px-0">← {{ __($quote || $order->ordered_on === null ? 'furniture_orders.quotes' : 'furniture_orders.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $order->customer() }}</h1><p class="text-gray-700">{{ Display::digits($order->title()) }}</p><p class="text-sm text-gray-600">{{ Display::digits($order->code()) }}@if ($order->valid_until && $quote) · {{ __('furniture_orders.valid', ['day' => Display::date($order->valid_until)]) }}@endif</p></div>@include('furniture_orders::partials.state')</div>
    <div class="max-w-3xl space-y-4">
        @error('form')<p class="error">{{ $message }}</p>@enderror
        @if ($order->state === 'cancelled')<p class="card text-sm">{{ $order->cancel_reason ? __('furniture_orders.show.cancelled', ['reason' => $order->cancel_reason]) : __('furniture_orders.show.not_taken') }}</p>@endif
        <div class="flex flex-wrap gap-2">
            @if ($boss && $see && $open && ! $order->isBilled())<a href="{{ route('panel.furniture_orders.bill', $order) }}" class="btn-primary">{{ __('furniture_orders.show.bill') }}</a>@endif
            @if ($manage && $open && $order->isBilled())<form method="POST" action="{{ route('panel.furniture_orders.deliver', $order) }}">@csrf<button type="submit" class="btn-primary">{{ __('furniture_orders.show.deliver') }}</button></form>@endif
            @if ($manage && $order->canChange())<a href="{{ route('panel.furniture_orders.edit', $order) }}" class="btn-secondary">{{ __('furniture_orders.show.change') }}</a>@endif
            @if ($see)<a href="{{ route('panel.furniture_orders.paper', $order) }}" class="btn-secondary">{{ __($quote ? 'furniture_orders.show.paper' : 'furniture_orders.show.order_paper') }}</a>@endif
            <a href="{{ route('panel.furniture_orders.sheet', $order) }}" class="btn-secondary">{{ __('furniture_orders.show.sheet') }}</a>
        </div>

        <section class="card"><h2 class="font-semibold">{{ __('furniture_orders.show.pieces') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($order->pieces as $p)
            <li class="{{ $row }} py-2"><span><span class="font-medium">{{ $p->what }}@if ($p->qty > 1) × {{ Display::number($p->qty) }}@endif</span><span class="block text-sm text-gray-700">{{ $p->words() }}</span></span>@if ($see)<span class="shrink-0 text-right">{{ $p->price_paisa === null ? __('furniture_orders.no_price') : Money::show($p->paisa) }}@if ($p->qty > 1 && $p->price_paisa !== null)<span class="block text-sm text-gray-600">{{ __('furniture_orders.show.one', ['sum' => Money::show($p->price_paisa)]) }}</span>@endif</span>@endif</li>@endforeach</ul>
            @if ($see)<div class="space-y-1 border-t border-gray-200 pt-2">@if ($order->discount_paisa > 0)<p class="{{ $row }}"><span>{{ __('furniture_orders.show.discount') }}</span><span>- {{ Money::show($order->discount_paisa) }}</span></p>@endif @if ($asked['vat'] > 0)<p class="{{ $row }} text-sm text-gray-600"><span>{{ __('furniture_orders.show.vat') }}</span><span>{{ Money::show($asked['vat']) }}</span></p>@endif<p class="{{ $row }} font-semibold"><span>{{ __('furniture_orders.show.total') }}</span><span>{{ Money::show($asked['total']) }}</span></p></div>@endif
            <dl class="mt-3 space-y-1 text-sm">
                @if ($order->ready_on)<div class="{{ $row }}"><dt class="text-gray-600">{{ __('furniture_orders.fields.ready_on') }}</dt><dd @class(['font-medium', 'text-rose-700' => $order->isLate()])>{{ Display::date($order->ready_on) }}@if ($order->isLate()) ({{ __('furniture_orders.late') }})@endif</dd></div>@endif
                @if (filled($order->place))<div class="{{ $row }}"><dt class="shrink-0 text-gray-600">{{ __('furniture_orders.show.place') }}</dt><dd class="text-right">{{ $order->place }}</dd></div>@endif
            </dl>@if (filled($order->note))<p class="mt-2 whitespace-pre-line text-sm">{{ $order->note }}</p>@endif</section>

        @if ($quote && $manage)
            <section class="card"><h2 class="font-semibold">{{ __('furniture_orders.show.make_order') }}</h2>
                @if ($order->pieces->contains(fn ($p) => $p->price_paisa === null))<p class="mt-1 text-sm">{{ $see ? __('furniture_orders.show.unpriced') : __('furniture_orders.form.no_money') }}</p>
                @else<p class="help">{{ __('furniture_orders.show.make_help') }}</p><form method="POST" action="{{ route('panel.furniture_orders.order', $order) }}" class="mt-2 space-y-3" novalidate>@csrf
                    @if ($order->party_id === null)@include('furniture_orders::partials.who', ['quote' => false, 'chosen' => null, 'name' => $order->buyer_name])@endif
                    <div class="max-w-xs"><x-form.date name="ready_on" :label="__('furniture_orders.fields.ready_on')" :value="$order->ready_on?->toDateString()" /></div>
                    <button type="submit" class="btn-primary">{{ __('furniture_orders.show.make_order') }}</button></form>@endif
                <details class="mt-3 text-sm"><summary class="cursor-pointer text-gray-600">{{ __('furniture_orders.show.decline') }}</summary><form method="POST" action="{{ route('panel.furniture_orders.decline', $order) }}" class="mt-2 flex items-end gap-2" novalidate>@csrf<div class="min-w-0 flex-1"><x-form.text name="reason" id="decline_reason" :label="__('furniture_orders.fields.reason')" maxlength="200" /></div><button type="submit" class="btn-secondary shrink-0">{{ __('furniture_orders.show.decline_save') }}</button></form></details></section>
        @endif
        @if ($text !== null)<section class="card text-sm"><h2 class="font-semibold">{{ __('furniture_orders.show.text') }}</h2><p class="mt-2 select-all whitespace-pre-line rounded-lg bg-gray-50 px-3 py-2">{{ $text }}</p></section>@endif

        @if ($order->ordered_on !== null)
            <section class="card"><h2 class="font-semibold">{{ __('furniture_orders.show.steps') }}</h2>
                <p class="mt-1 text-sm text-gray-700">@foreach (['ordered_on', 'started_on', 'finished_on', 'billed_on', 'delivered_on'] as $d)@if ($order->$d)<span class="mr-3 inline-block">{{ __('furniture_orders.show.days.'.$d) }}: {{ Display::date($order->$d) }}</span>@endif @endforeach</p>
                @if ($manage && $open)<div class="mt-3 flex flex-wrap gap-2">@foreach (['ordered' => [['making', 'start', 'btn-primary'], ['ready', 'is_ready', 'btn-secondary']], 'making' => [['ready', 'is_ready', 'btn-primary'], ['ordered', 'back_ordered', 'btn-secondary']], 'ready' => [['making', 'back_making', 'btn-secondary']]][$order->state] as [$to, $word, $class])<form method="POST" action="{{ route('panel.furniture_orders.step', $order) }}">@csrf<input type="hidden" name="to" value="{{ $to }}"><button type="submit" class="{{ $class }}">{{ __('furniture_orders.show.'.$word) }}</button></form>@endforeach</div>@endif
                @if ($manage && $order->state === 'delivered')<form method="POST" action="{{ route('panel.furniture_orders.undeliver', $order) }}" class="mt-2">@csrf<button type="submit" class="btn-link !px-0 text-sm">{{ __('furniture_orders.show.undeliver') }}</button></form>@endif</section>
        @endif

        <section class="card"><h2 class="font-semibold">{{ __('furniture_orders.show.photos') }}</h2>
            @if ($order->fits_on)<p class="mt-1 text-sm text-emerald-800">{{ __('furniture_orders.show.fits_on', ['day' => Display::date($order->fits_on), 'name' => (string) $order->fitter?->name]) }}</p>@elseif ($quote || $open)<p class="help">{{ __('furniture_orders.show.fits_ask') }}</p>@endif
            @if ($order->photos->isNotEmpty())<ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-4">@foreach ($order->photos as $i => $photo)<li><a href="{{ route('panel.furniture_orders.photo', [$order, $photo]) }}"><img src="{{ route('panel.furniture_orders.photo', [$order, $photo]) }}" alt="{{ __('furniture_orders.show.photo', ['n' => Display::number($i + 1)]) }}" loading="lazy" class="aspect-square w-full rounded-lg object-cover"></a>@if ($manage)<form method="POST" action="{{ route('panel.furniture_orders.photos.drop', [$order, $photo]) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-sm">{{ __('furniture_orders.show.photo_drop') }}</button></form>@endif</li>@endforeach</ul>@endif
            @if ($manage && ($quote || $open))<div class="mt-3 flex flex-wrap items-end gap-3"><form method="POST" action="{{ route('panel.furniture_orders.fits', $order) }}">@csrf<input type="hidden" name="yes" value="{{ $order->fits_on ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ __($order->fits_on ? 'furniture_orders.show.fits_undo' : 'furniture_orders.show.fits') }}</button></form></div>
                @if ($order->photos->count() < $most)<form method="POST" action="{{ route('panel.furniture_orders.photos', $order) }}" enctype="multipart/form-data" class="mt-3">@csrf<label for="photos" class="label">{{ __('furniture_orders.fields.photos') }}</label><input type="file" id="photos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" class="block w-full text-sm"><p class="help">{{ __('furniture_orders.show.photos_help', ['n' => Display::number($most)]) }}</p>@foreach (['photos', 'photos.0', 'photos.1', 'photos.2', 'photos.3'] as $k)@error($k)<p class="error">{{ $message }}</p>@enderror @endforeach<button type="submit" class="btn-secondary mt-2">{{ __('furniture_orders.show.photos_add') }}</button></form>@endif @endif</section>

        @if ($order->ordered_on !== null)
            @if ($money !== null)@include('furniture_orders::partials.money')
            @elseif ($open && Access::allows('commerce.furniture.money.take'))@include('furniture_orders::partials.pay')@endif
            @includeWhen(view()->exists('furniture_makes::partials.of_order'), 'furniture_makes::partials.of_order', ['operation' => $order->operation])
            @includeWhen(view()->exists('work_wages::partials.of_operation'), 'work_wages::partials.of_operation', ['operation' => $order->operation, 'trade' => 'furniture'])
            @if ($result !== null)@include('furniture_orders::partials.result')@endif
        @endif

        @if ($order->changes->isNotEmpty())<details class="card text-sm"><summary class="cursor-pointer font-semibold">{{ __('furniture_orders.show.history') }}</summary><ul class="mt-2 space-y-3">@foreach ($order->changes as $c)<li>@include('furniture_orders::partials.change')</li>@endforeach</ul></details>@endif
        <div class="flex flex-wrap gap-3">@if ($manage)<form method="POST" action="{{ route('panel.furniture_orders.copy', $order) }}">@csrf<input type="hidden" name="form_key" value="{{ $key }}"><button type="submit" class="btn-secondary">{{ __('furniture_orders.show.copy') }}</button></form>@endif
            @if ($boss && $see && $open && ! $order->isBilled())<a href="{{ route('panel.furniture_orders.cancel', $order) }}" class="btn-link !px-0 !text-rose-700">{{ __('furniture_orders.show.cancel') }}</a>@endif</div>
    </div>
</x-layouts.panel>
