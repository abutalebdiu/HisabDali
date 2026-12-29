{{-- M66.04 Returns to publishers: list. Needs $returns (with party and vouchers). Written by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $sums = Access::allows('core.purchase.purchase.view'); @endphp
<x-layouts.panel :title="__('publisher_returns.title')">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold sm:text-2xl">{{ __('publisher_returns.title') }}</h1>
        @allowed('core.purchase.return.create')<a href="{{ route('panel.publisher_returns.create') }}" class="btn-primary">+ {{ __('publisher_returns.new') }}</a>@endallowed
    </div>
    @include('book_seasons::partials.returns_nav', ['at' => 'list'])
    @if ($returns->isEmpty())<p class="card max-w-2xl text-gray-600">{{ __('publisher_returns.none') }}</p>@else
        <ul class="card max-w-2xl divide-y divide-gray-100 !p-0">
            @foreach ($returns as $r)
                <li><a href="{{ route('panel.publisher_returns.show', $r) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ $r->party?->name }}</span><span class="block text-sm text-gray-600">{{ Display::date($r->returned_on) }}@if ($r->state() !== 'stands') · {{ __('publisher_returns.states.'.$r->state()) }}@endif</span></span>@if ($sums)<span class="shrink-0 font-semibold">{{ Money::show($r->value()) }}</span>@endif</a></li>
            @endforeach
        </ul>
        <div class="mt-4">{{ $returns->links() }}</div>
    @endif
</x-layouts.panel>
