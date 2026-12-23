{{-- M22.04 SMS to buyers at the seller's cost. Needs $rows, $chosen, $balance, $month, $canSave, $last. Added by hand (batch 15). --}}
@php use App\Modules\OrderMessages\Support\OrderEvents; use App\Support\Display; $chosen = \App\Support\TickBox::picked('events', $chosen); @endphp
<x-layouts.panel :title="__('order_messages.panel.title')">
    <h1 class="text-xl font-semibold">{{ __('order_messages.panel.title') }}</h1>
    <p class="mt-1 mb-4 max-w-2xl text-sm text-gray-600">{{ __('order_messages.panel.intro') }}</p>

    <section class="card mb-4 flex flex-wrap items-center justify-between gap-3">
        <div><p class="text-sm text-gray-600">{{ __('order_messages.panel.balance') }}</p><p class="text-xl font-semibold">{{ Display::number($balance) }}</p>
            <p class="text-xs text-gray-500">{{ __('order_messages.panel.month', ['count' => Display::number($month['n']), 'parts' => Display::number($month['segments'])]) }}</p></div>
        @allowed('core.billing.sms.view')<a href="{{ route('panel.sms_purchases.index') }}" class="btn-secondary">{{ __('order_messages.panel.buy') }}</a>@endallowed
    </section>
    @if ($balance < 1 && $chosen !== [])<p class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900" role="alert">{{ __('order_messages.panel.low') }}</p>@endif

    <form method="POST" action="{{ route('panel.seller_messages.update') }}" class="card">
        @csrf
        @method('PUT')
        {{ \App\Support\TickBox::mark('events') }}
        <ul class="divide-y divide-gray-100">
            @foreach ($rows as $event => $row)
                <li class="py-3">
                    <label class="flex items-start gap-3">
                        <input type="checkbox" name="events[]" value="{{ $event }}" @checked($row['byPlatform'] || in_array($event, $chosen, true)) @disabled($row['byPlatform'] || ! $canSave) class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600">
                        <span class="min-w-0 flex-1"><span class="font-medium">{{ OrderEvents::label(OrderEvents::BUYER, $event) }}</span>
                            <span class="block text-xs text-gray-500">{{ $row['byPlatform'] ? __('order_messages.panel.paid_by_us') : __('order_messages.panel.costs', ['count' => Display::number($row['segments'])]) }}</span>
                            <span class="mt-1 block text-sm text-gray-600">{{ $row['example'] }}</span></span>
                    </label>
                    {{-- A choice made before HisabDali took it over is kept for later. --}}
                    @if ($row['byPlatform'] && in_array($event, $chosen, true))<input type="hidden" name="events[]" value="{{ $event }}">@endif
                </li>
            @endforeach
        </ul>
        @if ($canSave)
            <button type="submit" class="btn-primary mt-3">{{ __('order_messages.save') }}</button>
        @else
            <p class="help">{{ __('order_messages.panel.read_only') }}</p>
        @endif
    </form>
    <p class="help mt-2">{{ __('order_messages.panel.code') }}</p>

    <h2 class="mt-6 mb-2 font-semibold">{{ __('order_messages.last') }}</h2>
    @include('order_messages::partials.list', ['rows' => $last, 'admin' => false])
</x-layouts.panel>
