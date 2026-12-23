{{-- M79.10 Gratuity (/panel/staff_funds/gratuity?day=). Needs $set, $on, $day, $today, $rows, $vouchers. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display; $g = fn (string $k) => __('staff_funds.gratuity.'.$k); $pay = Access::allows('hr.fund.pay'); $missing = (int) $rows->sum('missing'); @endphp
<x-layouts.panel :title="$g('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $g('title') }}</h1><p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $g('intro') }}</p>
    @include('staff_funds::partials.nav', ['at' => 'gratuity'])
    @if ($on)@include('staff_funds::partials.law', ['part' => 'gratuity'])@else @include('staff_funds::partials.off', ['part' => 'gratuity'])@endif
    @if ($on || $rows->sum('set_aside') > 0)
        <form method="GET" action="{{ route('panel.staff_funds.gratuity.index') }}" class="mb-4 flex flex-wrap items-end gap-2"><div><label for="as_of" class="label">{{ $g('as_of') }}</label><input type="date" id="as_of" name="day" value="{{ $day }}" max="{{ $today }}" class="input"></div><button type="submit" class="btn-secondary">{{ $g('show') }}</button><a href="{{ route('panel.staff_funds.gratuity.index', ['day' => $day, 'print' => 1]) }}" class="btn-secondary">{{ __('staff_funds.pf.print') }}</a></form>
        @if ($rows->isEmpty())<p class="card text-gray-600">{{ $g('none') }}</p>@else<div class="card overflow-x-auto p-0">@include('staff_funds::gratuity._table', ['pick' => $pay && $on])</div><p class="help">{{ __('staff_funds.help.daily') }}</p>@endif
        @if ($pay && $on && $rows->isNotEmpty())
            <section class="card mt-4 max-w-3xl" aria-labelledby="set-title"><h2 id="set-title" class="font-semibold">{{ $g('set_title') }}</h2><p class="help mb-3">{{ __('staff_funds.help.aside') }}</p>
                @if ($missing === 0)<p class="text-sm text-gray-600">{{ $g('nothing') }}</p>@else<form id="set-form" method="POST" action="{{ route('panel.staff_funds.gratuity.store') }}" class="flex flex-wrap items-end gap-3" novalidate>@csrf<input type="hidden" name="day" value="{{ $day }}"><x-form.text name="note" :label="__('staff_funds.fields.note')" maxlength="200" /><button type="submit" class="btn-primary">{{ $g('set') }} ({{ Money::show($missing) }})</button></form>@endif
                @error('day')<p class="error">{{ $message }}</p>@enderror</section>
        @endif
    @endif
    @if ($vouchers->isNotEmpty())
        <h2 class="mb-2 mt-6 font-semibold">{{ $g('last') }}</h2>
        <div class="card overflow-x-auto p-0"><table class="table"><tbody>@foreach ($vouchers as $v)<tr @class(['text-gray-500' => $v->status !== 'posted'])><td class="whitespace-nowrap">{{ Display::date($v->voucher_date) }}</td><td>{{ Display::digits($v->number) }}</td><td class="whitespace-nowrap text-right font-medium">{{ Money::show($v->total_paisa) }}</td><td class="text-right">@if ($v->status !== 'posted'){{ __('staff_funds.columns.undone') }}@elseif ($pay)@include('staff_funds::partials.undo', ['action' => route('panel.staff_funds.undo', $v->id)])@endif</td></tr>@endforeach</tbody></table></div>
    @endif
</x-layouts.panel>
