{{-- M49.05 The years with their profit (/panel/coop_profit), and what is still to give. Needs what ProfitController::index gives. Added by hand (batch 31). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon;
    $w = fn (string $k, array $v = []) => __('coop_profit.'.$k, $v);
@endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('coop_members::partials.nav', ['at' => 'profit'])
    @if ($open > 0 || $fund > 0)<section class="card mb-4 max-w-3xl space-y-2 text-sm">
        @if ($open > 0)<p class="text-base font-medium">{{ $w('index.open', ['n' => Display::number($people), 'sum' => Money::show($open)]) }}</p>@endif
        @if ($fund > 0)<p>{{ $w('index.fund', ['sum' => Money::show($fund)]) }}</p>@endif
        @if ($may)<p><a href="{{ route('panel.coop_profit.pay') }}" class="btn-primary">{{ $w('index.pay') }}</a></p>@endif
    </section>@endif
    @if ($years->isEmpty())<p class="card max-w-3xl text-gray-600">{{ $w('index.none') }}</p>
    @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($years as $y)
        @php $share = $shares->get($y['starts_on']); $state = $y['state'] !== 'closed' ? $y['state'] : ($share?->isBooked() ? 'booked' : ($y['profit'] <= 0 ? 'loss' : ($share ? 'draft' : 'closed'))); @endphp
        <li><a href="{{ route('panel.coop_profit.show', $y['starts_on']) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
            <span><span class="block text-base font-medium text-emerald-800">{{ $w('year', ['year' => Display::digits($y['name'])]) }}</span><span class="text-sm text-gray-600">{{ $w('range', ['from' => Display::date(Carbon::parse($y['starts_on'])), 'to' => Display::date(Carbon::parse($y['ends_on']))]) }}</span></span>
            <span class="shrink-0 text-right text-sm"><span @class(['block font-semibold tabular-nums', 'text-red-700' => $y['profit'] < 0])>{{ $y['state'] === 'closed' ? Money::signed((int) $y['profit']) : $w('index.so_far', ['sum' => Money::signed((int) $y['profit'])]) }}</span>
                <span @class(['mt-1 inline-block rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-800' => in_array($state, ['closed', 'booked'], true), 'bg-amber-100 text-amber-900' => in_array($state, ['draft', 'next', 'open'], true), 'bg-gray-100 text-gray-600' => in_array($state, ['running', 'empty', 'loss'], true)])>{{ $w('state.'.$state) }}</span></span></a></li>
    @endforeach</ul>@endif
    <p class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-sm"><a href="{{ route('panel.coop_profit.given') }}" class="underline">{{ $w('index.given') }}</a><a href="{{ route('panel.coop_profit.report') }}" class="underline">{{ $w('index.report') }}</a></p>
</x-layouts.panel>
