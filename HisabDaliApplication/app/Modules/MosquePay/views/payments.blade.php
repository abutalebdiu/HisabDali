{{-- M48.03 Times of paying (/panel/mosque_pay/payments). Needs $runs. Added by hand (batch 30). --}}
@php use App\Modules\MosquePay\Support\PayHouses; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="PayHouses::say('payments.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ PayHouses::say('payments.title') }}</h1>
    @include('mosque_pay::partials.nav', ['at' => 'payments'])
    @if ($runs->isEmpty())<p class="card max-w-3xl text-gray-600">{{ PayHouses::say('payments.none') }}</p>@else
    <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($runs as $run) @php $live = $run->payments->filter->stands(); $names = $run->payments->map(fn ($p) => $p->staff?->name())->filter()->values(); @endphp
        <li><a href="{{ PayHouses::route('payment', $run) }}" class="flex justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ Display::date($run->paid_on) }} · {{ $run->account?->label() }}</span><span class="block truncate text-gray-600">{{ $names->take(3)->implode(', ') }}@if ($names->count() > 3) {{ PayHouses::say('payments.more', ['n' => Display::number($names->count() - 3)]) }}@endif</span></span><span class="shrink-0 text-right"><span class="font-semibold tabular-nums">{{ Money::show((int) $live->sum('amount_paisa')) }}</span>@if ($live->count() < $run->payments->count())<span class="block text-xs text-red-700">{{ PayHouses::say('undone') }}: {{ Display::number($run->payments->count() - $live->count()) }}</span>@endif</span></a></li>
    @endforeach</ul>
    <div class="mt-4">{{ $runs->links() }}</div>@endif
</x-layouts.panel>
