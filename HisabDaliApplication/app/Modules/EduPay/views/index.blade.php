{{-- M74.04 The teachers, this month so far, what they are owed (/panel/coaching_pay). Needs what EduPayController::index gives. Added by hand (batch 44). --}}
@php use App\Modules\EduPay\Support\Reckon; use App\Modules\Ledger\Support\Money; @endphp
<x-layouts.panel :title="__('edu_pay.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('edu_pay.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('edu_pay.intro') }}</p>
    @include('edu_pay::partials.nav', ['at' => 'index'])
    @if ($teachers->isEmpty())
        <p class="card max-w-3xl text-gray-600">{{ __('edu_pay.no_teachers') }} @if (\App\Support\Access\Access::allows('education.coaching.batch.view'))<a href="{{ route('panel.coaching_teachers.index') }}" class="btn-link !px-0">{{ __('edu_pay.buttons.teachers') }}</a>@endif</p>
    @else
        @if ($manage)
            <div class="mb-4 flex max-w-3xl flex-col gap-2 sm:flex-row sm:flex-wrap">
                @if (! $rated)<a href="{{ route('panel.coaching_pay.rates.create') }}" class="btn-primary justify-center py-3">{{ __('edu_pay.buttons.rate') }}</a>
                @else
                    @if ($last)<a href="{{ route('panel.coaching_pay.month', ['month' => $last]) }}" class="btn-primary justify-center py-3">{{ __('edu_pay.buttons.reckon', ['month' => Reckon::name($last)]) }}</a>@endif
                    <a href="{{ route('panel.coaching_pay.month', ['month' => $month]) }}" @class(['justify-center py-3', $last ? 'btn-secondary' : 'btn-primary'])>{{ __('edu_pay.buttons.reckon', ['month' => Reckon::name($month)]) }}</a>
                @endif
                @if ($total > 0)<a href="{{ route('panel.coaching_pay.give') }}" class="btn-secondary justify-center py-3">{{ __('edu_pay.buttons.give') }}</a>@endif
            </div>
        @endif
        <div class="card mb-4 max-w-3xl !p-3"><p class="text-sm text-gray-600">{{ __('edu_pay.owed_all') }}</p><p class="text-lg font-semibold tabular-nums">{{ Money::show($total) }}</p></div>
        <ul class="card max-w-3xl divide-y divide-gray-100 !p-0">
            @foreach ($teachers as $t) @php $id = (string) $t->getKey(); $owed = $balances[$id]['owed']; $row = $now->get($id); $sum = (int) ($written[$id] ?? 0) + ($row['sum'] ?? 0); @endphp
                <li><a href="{{ route('panel.coaching_pay.teacher', $t) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block font-medium">{{ $t->name() }}@if ($t->subject) <span class="font-normal text-gray-600">({{ $t->subject }})</span>@endif</span>
                        @if ($row['hr'] ?? false)<span class="block text-sm text-gray-600">{{ __('edu_pay.open.in_hr') }}</span>@else<span class="block text-sm text-gray-600">{{ __('edu_pay.so_far', ['sum' => Money::show($sum)]) }}</span>@endif
                        @if (($row['open'] ?? []) !== [])<span class="block text-sm text-amber-800">{{ __('edu_pay.look') }}</span>@endif</span>
                    <span class="shrink-0 text-right text-sm">@if ($owed > 0)<span class="block text-xs text-gray-600">{{ __('edu_pay.owed') }}</span><span class="font-semibold tabular-nums">{{ Money::show($owed) }}</span>@else<span class="text-gray-500">{{ __('edu_pay.nothing_owed') }}</span>@endif</span>
                </a></li>
            @endforeach
        </ul>
    @endif
</x-layouts.panel>
