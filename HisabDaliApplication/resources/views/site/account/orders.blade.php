{{-- PG-P21 আমার অর্ডার / My orders: every order, newest first, filter by status; track a live one or buy again. Sample data in MS1a. --}}
@php use App\Support\Display; use App\Support\Site\SampleAccount; @endphp

<x-layouts.site :title="__('account.orders.title')">
    @include('site.partials.page-head', ['heading' => __('account.orders.title'), 'intro' => __('account.orders.intro'), 'parent' => [__('account.menu'), route('account.home')]])

    <section class="mx-auto max-w-4xl px-4 py-8">
        <nav class="flex gap-2 overflow-x-auto text-sm" aria-label="{{ __('account.fields.kind') }}">
            <a href="{{ route('account.orders') }}" @class(['whitespace-nowrap rounded-full px-4 py-2 font-medium', 'bg-emerald-600 text-white' => $status === null, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $status !== null])>{{ __('account.orders.all') }} ({{ Display::number(count($all)) }})</a>
            @foreach (SampleAccount::ORDER_STATUSES as $s)
                @php $n = count(array_filter($all, fn ($o) => $o['status'] === $s)); @endphp
                <a href="{{ route('account.orders', ['status' => $s]) }}" @class(['whitespace-nowrap rounded-full px-4 py-2 font-medium', 'bg-emerald-600 text-white' => $status === $s, 'bg-gray-100 text-gray-700 hover:bg-gray-200' => $status !== $s])>{{ __('account.orders.statuses.'.$s) }} ({{ Display::number($n) }})</a>
            @endforeach
        </nav>

        <div class="mt-5 rounded-2xl border border-gray-200 bg-white px-5 shadow-sm">
            @if ($orders === [])
                <div class="py-12 text-center">
                    <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-gray-100 text-gray-400">@include('site.partials.icon', ['name' => 'box', 'class' => 'h-7 w-7'])</span>
                    <p class="mt-3 text-gray-600">{{ $all === [] ? __('account.orders.empty_all') : __('account.orders.empty') }}</p>
                    <a href="{{ route('shop.products') }}" class="btn-primary mt-4 h-11 justify-center px-5">{{ __('account.orders.start') }}</a>
                </div>
            @else
                <ul class="divide-y divide-gray-100">
                    @foreach ($orders as $order)
                        @include('site.partials.order-row', ['order' => $order])
                    @endforeach
                </ul>
            @endif
        </div>
    </section>
</x-layouts.site>
