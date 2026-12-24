{{-- M48.03 One time of paying, with a slip for each person (/panel/mosque_pay/payments/{run}). Needs $run, $payments, $mayUndo. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $live = $payments->filter->stands(); @endphp
<x-layouts.panel :title="__('mosque_pay.payments.one')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_pay.payments') }}" class="btn-link !px-0">← {{ __('mosque_pay.payments.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('mosque_pay.payments.one') }} · {{ Money::show((int) $live->sum('amount_paisa')) }}</h1>
    <p class="mb-3 text-gray-700">{{ implode(' · ', array_filter([Display::date($run->paid_on), $run->account?->label(), $run->fund?->label(), $run->reference, $run->note])) }}</p>
    @foreach (['form', 'reason'] as $f)@error($f)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($payments as $p)
        <li class="px-4 py-3"><div class="flex justify-between gap-3"><span><a href="{{ route('panel.mosque_pay.person', $p->staff_id) }}" class="font-medium hover:underline">{{ $p->staff?->name() }}</a>@if ($p->stands())<a href="{{ route('panel.mosque_pay.slip', $p) }}" class="btn-link !px-0 block">{{ __('mosque_pay.buttons.slip') }}</a>@else<span class="block text-red-700">{{ __('mosque_pay.undone') }}</span>@endif</span><span @class(['shrink-0 font-semibold tabular-nums', 'text-gray-400 line-through' => ! $p->stands()])>{{ Money::show($p->amount_paisa) }}</span></div>
            @if ($mayUndo && $p->stands())@include('mosque_pay::partials.undo', ['action' => route('panel.mosque_pay.slip.undo', $p), 'title' => __('mosque_pay.buttons.undo_pay'), 'id' => $p->getKey()])@endif</li>
    @endforeach</ul>
    @if ($mayUndo && $live->count() > 1)<div class="card max-w-3xl"><p class="text-sm text-gray-600">{{ __('mosque_pay.payments.undo_help') }}</p>@include('mosque_pay::partials.undo', ['action' => route('panel.mosque_pay.payment.undo', $run), 'title' => __('mosque_pay.buttons.undo_all'), 'id' => 'all'])</div>@endif
</x-layouts.panel>
