{{-- M82.02 More food on an open order. Needs $order (lines), $sizes, $key. Added by hand (batch 46). --}}
<x-layouts.panel :title="$order->label()">
    <a href="{{ route('panel.rest_orders.show', $order) }}" class="btn-link !px-0">← {{ $order->label() }}</a>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $order->place() }}: {{ __('rest_orders.form.more') }}</h1>
    @if ($sizes->isEmpty())<p class="card max-w-2xl">{{ __('rest_orders.form.no_menu') }}</p>
    @else<form method="POST" action="{{ route('panel.rest_orders.add', $order) }}" class="max-w-2xl" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
        @component('rest_orders::partials.menu', ['sizes' => $sizes])
            @slot('buttons')
                <button type="submit" name="send" value="1" class="btn-primary flex-1 !py-3 text-base">{{ __('rest_orders.form.send') }}</button><button type="submit" class="btn-secondary flex-1 !py-3">{{ __('rest_orders.form.keep') }}</button>
            @endslot
        @endcomponent
    </form>@endif
</x-layouts.panel>
