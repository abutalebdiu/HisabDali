{{-- M43.05 Claims (/panel/laundry_claims?state=…). Needs $claims, $state (now, all or one), $writes. Added by hand (batch 27). --}}
@php use App\Modules\LaundryClaims\Models\LaundryClaim; use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('laundry_claims.title')">
    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('laundry_claims.title') }}</h1><p class="mt-1 max-w-3xl text-sm text-gray-600">{{ __('laundry_claims.intro') }}</p></div>
        @if ($writes)<a href="{{ route('panel.laundry_claims.create') }}" class="btn-primary">+ {{ __('laundry_claims.new') }}</a>@endif
    </div>
    @include('laundry_claims::partials.nav', ['at' => 'list'])
    <form method="GET" action="{{ route('panel.laundry_claims.index') }}" class="mb-3 flex items-end gap-2">
        <select name="state" class="input max-w-xs" aria-label="{{ __('laundry_claims.title') }}">
            <option value="">{{ __('laundry_claims.filter.now') }}</option>
            @foreach (LaundryClaim::STATES as $one)<option value="{{ $one }}" @selected($state === $one)>{{ __('laundry_claims.states.'.$one) }}</option>@endforeach
            <option value="all" @selected($state === 'all')>{{ __('laundry_claims.filter.all') }}</option>
        </select>
        <button type="submit" class="btn-secondary">{{ __('laundry_claims.report.show') }}</button>
    </form>
    @if ($claims->isEmpty())<p class="card text-gray-600">{{ __('laundry_claims.none') }}</p>
    @else
        <ul class="card divide-y divide-gray-100 p-0">
            @foreach ($claims as $claim)
                <li><a href="{{ route('panel.laundry_claims.show', $claim) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium">{{ $claim->what() }}</span><span class="block text-sm text-gray-700">{{ $claim->order->name() }} · {{ __('laundry_claims.kinds.'.$claim->kind) }} · {{ Display::date($claim->seen_on) }}</span></span>
                    <span class="shrink-0 text-right text-sm"><span class="block text-gray-700">{{ __('laundry_claims.states.'.$claim->state) }}</span>@if ($claim->state === 'agreed')<span class="block font-semibold tabular-nums text-rose-700">{{ Money::show($claim->left()) }}</span>@elseif ($claim->state === 'settled')<span class="block tabular-nums">{{ Money::show($claim->toPay()) }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $claims->links() }}</div>
    @endif
</x-layouts.panel>
