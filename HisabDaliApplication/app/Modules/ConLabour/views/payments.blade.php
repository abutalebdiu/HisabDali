{{-- M45.03 Times wages were paid. Needs $runs. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('con_labour.payments.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_labour.payments.title') }}</h1>
    @include('con_labour::partials.nav', ['at' => 'payments'])
    @if ($runs->isEmpty())<p class="card text-gray-600">{{ __('con_labour.payments.none') }}</p>
    @else
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach ($runs as $run) @php $live = $run->rows->pluck('payment')->reject->isReversed(); $off = $run->advances->reject->isUndone(); $names = $run->rows->toBase()->map(fn ($r) => $r->payment->party)->merge($run->advances->map(fn ($a) => $a->party))->filter()->unique('id'); @endphp
            <li><a href="{{ route('panel.con_labour.payment', $run) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span class="min-w-0"><span class="block font-medium">{{ Display::date($run->paid_on) }}</span><span class="block truncate text-sm text-gray-600">{{ $names->count() === 1 ? $names->first()->name : __('con_labour.people_n', ['n' => Display::number($names->count())]) }}@if ($run->project) · {{ $run->project->name }}@endif</span></span>
                <span class="shrink-0 text-right text-sm"><span class="block font-semibold tabular-nums">{{ Money::show((int) $live->sum('amount_paisa')) }}</span>@if ($off->isNotEmpty())<span class="block text-gray-600">{{ __('con_labour.advance.kinds.taken') }} {{ Money::show((int) $off->sum('amount_paisa')) }}</span>@endif @if ($live->count() + $off->count() < $run->rows->count() + $run->advances->count())<span class="text-red-700">{{ __('con_labour.workers.undone') }}</span>@else<span class="text-gray-600">{{ $run->account?->label() }}</span>@endif</span></a></li>
        @endforeach</ul>
        <div class="mt-4">{{ $runs->links() }}</div>
    @endif
</x-layouts.panel>
