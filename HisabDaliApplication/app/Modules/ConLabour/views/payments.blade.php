{{-- M45.03 Times wages were paid. Needs $runs. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('con_labour.payments.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_labour.payments.title') }}</h1>
    @include('con_labour::partials.nav', ['at' => 'payments'])
    @if ($runs->isEmpty())<p class="card text-gray-600">{{ __('con_labour.payments.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($runs as $run) @php $live = $run->rows->pluck('payment')->reject->isReversed(); $one = $run->rows->count() === 1 ? $run->rows->first()->payment->party?->name : null; @endphp
            <li><a href="{{ route('panel.con_labour.payment', $run) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ Display::date($run->paid_on) }}</span><span class="block truncate text-sm text-gray-600">{{ $one ?? __('con_labour.people_n', ['n' => Display::number($run->rows->count())]) }}@if ($run->project) · {{ $run->project->name }}@endif</span></span>
                <span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums">{{ Money::show((int) $live->sum('amount_paisa')) }}</span>@if ($live->count() < $run->rows->count())<span class="text-red-700">{{ __('con_labour.workers.undone') }}</span>@else<span class="text-gray-600">{{ $run->account?->label() }}</span>@endif</span></a></li>
        @endforeach</ul>
        <div class="mt-4">{{ $runs->links() }}</div>
    @endif
</x-layouts.panel>
