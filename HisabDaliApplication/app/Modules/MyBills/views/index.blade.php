{{-- M56.01 Bills to pay: late, this month, next month, paid this month, all bills. Needs what MyBillController::index gives. Added by hand (batch 34). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<x-layouts.panel :title="__('my_bills.title')">
    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-xl font-semibold sm:text-2xl">{{ __('my_bills.title') }}</h1><p class="mt-1 max-w-2xl text-sm text-gray-600">{{ __('my_bills.help') }}</p></div>
        @if ($manage)<a href="{{ route('panel.my_bills.create') }}" class="btn-primary">+ {{ __('my_bills.new') }}</a>@endif
    </div>
    @if ($bills->isEmpty())<p class="card mb-3 max-w-2xl text-gray-600">{{ __('my_bills.none') }}</p>@if ($manage)@include('my_bills::partials.kinds')<div class="mb-4"></div>@endif @endif
    @foreach (['late' => $late, 'now' => $now, 'next' => $next] as $part => $rows)
        @if ($rows->isNotEmpty() || ($part === 'now' && $bills->isNotEmpty()))
            <section class="mb-4 max-w-2xl"><h2 @class(['mb-1 font-semibold', 'text-red-700' => $part === 'late'])>{{ __('my_bills.parts.'.$part) }}</h2>
                @if ($rows->isEmpty())<p class="card text-gray-600">{{ __('my_bills.all_done') }}</p>@else<ul class="card divide-y divide-gray-100 !p-0">@foreach ($rows as $r)@include('my_bills::partials.row', ['r' => $r])@endforeach</ul>@endif</section>
        @endif
    @endforeach
    @if ($paid->isNotEmpty())<section class="mb-4 max-w-2xl"><h2 class="mb-1 font-semibold">{{ __('my_bills.parts.paid') }}</h2>
        <ul class="card divide-y divide-gray-100 !p-0">@foreach ($paid as $run)<li><a href="{{ route('panel.my_bills.show', $run->recurring_bill_id) }}" class="flex justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span>{{ $run->name }}<span class="block text-sm text-gray-600">{{ Display::date($run->paid_on) }}</span></span><span class="shrink-0">{{ Money::show((int) $run->paid_paisa) }}</span></a></li>@endforeach</ul></section>@endif
    @if ($bills->isNotEmpty())<details class="card max-w-2xl"><summary class="cursor-pointer font-medium">{{ __('my_bills.every', ['n' => Display::number($bills->count())]) }}</summary>
        <ul class="mt-2 divide-y divide-gray-100">@foreach ($bills as $bill)<li><a href="{{ route('panel.my_bills.show', $bill) }}" class="flex min-h-12 items-center justify-between gap-3 py-2 hover:underline"><span>{{ $bill->name }}</span>@if (! $bill->active)<span class="text-sm text-gray-600">{{ __('my_bills.stopped') }}</span>@endif</a></li>@endforeach</ul></details>@endif
</x-layouts.panel>
