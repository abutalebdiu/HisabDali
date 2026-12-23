{{--
    M43.01 Where is this piece (/panel/laundry_pieces?q=123-4)? The box is
    ready for a scanner: it types the tag and presses Enter. The work shows
    its buttons here (laundry_work::partials.piece gets $piece). Needs
    $words, $isTag, $piece, $orders. Added by hand (batch 27).
--}}
@php use App\Modules\LaundryPrices\Support\LaundryWords; use App\Support\Access\Access; use App\Support\Display; @endphp
<x-layouts.panel :title="__('laundry_orders.pieces.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_orders.pieces.title') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_orders.pieces.intro') }}</p>
    <form method="GET" action="{{ route('panel.laundry_pieces.index') }}" class="mb-4 flex max-w-xl gap-2" role="search">
        <input type="search" name="q" value="{{ $piece ? '' : $words }}" maxlength="60" autofocus autocomplete="off" class="input !py-3 text-lg" placeholder="{{ Display::digits('123-4') }}" aria-label="{{ __('laundry_orders.search') }}"><button type="submit" class="btn-primary">{{ __('laundry_orders.pieces.find') }}</button>
    </form>
    @if ($piece)
        <section class="card max-w-xl space-y-2">
            <p class="text-2xl font-bold tabular-nums">{{ $piece->tagText() }}</p>
            <p class="text-lg font-medium">{{ $piece->line?->label() }}</p>
            <p>{{ __('laundry_orders.pieces.where') }}: <strong>{{ __('laundry_orders.piece_states.'.$piece->state) }}</strong>@if ($piece->given_at) · {{ __('laundry_orders.pieces.given', ['day' => Display::date($piece->given_at->timezone('Asia/Dhaka'))]) }}@endif</p>
            @if ($piece->note)<p class="text-amber-900">{{ $piece->note }}</p>@endif
            <p class="text-sm text-gray-700">{{ __('laundry_orders.due_short', ['day' => LaundryWords::day($piece->order->due_on).($piece->order->due_at ? ', '.LaundryWords::time($piece->order->due_at) : '')]) }} · {{ $piece->order->name() }}</p>
            @include('laundry_orders::partials.state', ['order' => $piece->order])
            <p><a href="{{ route('panel.laundry_orders.show', $piece->order) }}" class="btn-secondary">{{ __('laundry_orders.pieces.order', ['n' => $piece->order->number()]) }}</a></p>
        </section>
        <div class="mt-4 max-w-xl space-y-4">@includeIf('laundry_work::partials.piece') @if ($piece->order->state !== 'cancelled' && Access::allows('service.laundry.claim.view') && Access::allowsAny(['service.laundry.work.manage', 'service.laundry.claim.manage']))<p><a href="{{ route('panel.laundry_claims.create', ['piece' => $piece->getKey()]) }}" class="btn-link !px-0">{{ __('laundry_orders.pieces.claim') }}</a></p>@endif</div>
    @elseif ($isTag)<p class="card max-w-xl">{{ __('laundry_orders.pieces.none') }}</p>
    @elseif ($words !== '')
        @if ($orders->isEmpty())<p class="card max-w-xl">{{ __('laundry_orders.pieces.none_order') }}</p>
        @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($orders as $order)@include('laundry_orders::partials.item')@endforeach</ul>@endif
    @endif
</x-layouts.panel>
