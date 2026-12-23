{{-- M45.03 One time of paying. Needs $run, $payments, $offs, $workers, $owed, $mayUndo. Added by hand (batch 28). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $live = $payments->reject->isReversed(); @endphp
<x-layouts.panel :title="__('con_labour.payments.one')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_labour.payments') }}" class="btn-link !px-0">← {{ __('con_labour.payments.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('con_labour.payments.one') }} · {{ Money::show((int) $live->sum('amount_paisa')) }}</h1>
    <p class="mb-3 text-gray-700">{{ Display::date($run->paid_on) }} · {{ $run->account?->label() }}@if ($run->project) · {{ $run->project->name }}@endif @if ($run->note) · {{ $run->note }}@endif</p>
    @error('labour')<p class="alert-error mb-3" role="alert">{{ $message }}</p>@enderror
    <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($payments as $p) @php $id = (string) $p->party_id; @endphp
        <li class="flex justify-between gap-3 px-4 py-3"><span>@if (isset($workers[$id]))<a href="{{ route('panel.con_labour.worker', $workers[$id]) }}" class="font-medium hover:underline">{{ $p->party?->name }}</a>@else{{ $p->party?->name }}@endif<span class="block text-gray-600">@if ($p->isReversed())<span class="text-red-700">{{ __('con_labour.workers.undone') }}: {{ $p->reverse_reason }}</span>@else{{ __('con_labour.owed') }} {{ Money::show(max(0, $owed[$id] ?? 0)) }}@endif</span></span><span @class(['shrink-0 font-semibold tabular-nums', 'line-through text-gray-400' => $p->isReversed()])>{{ Money::show((int) $p->amount_paisa) }}</span></li>
    @endforeach
    @foreach ($offs as $a) @php $id = (string) $a->party_id; @endphp
        <li class="flex justify-between gap-3 px-4 py-3"><span>@if (isset($workers[$id]))<a href="{{ route('panel.con_labour.worker', $workers[$id]) }}" class="font-medium hover:underline">{{ $a->party?->name }}</a>@else{{ $a->party?->name }}@endif<span class="block text-gray-600">{{ __('con_labour.advance.kinds.taken') }}@if ($a->isUndone()) · <span class="text-red-700">{{ __('con_labour.workers.undone') }}: {{ $a->undone_reason }}</span>@endif</span></span><span @class(['shrink-0 font-semibold tabular-nums', 'line-through text-gray-400' => $a->isUndone()])>{{ Money::show($a->amount_paisa) }}</span></li>
    @endforeach</ul>
    @if ($mayUndo && ($live->isNotEmpty() || $offs->reject->isUndone()->isNotEmpty()))@include('con_labour::partials.undo', ['action' => route('panel.con_labour.payment.undo', $run), 'title' => __('con_labour.buttons.'.($live->count() + $offs->reject->isUndone()->count() > 1 ? 'undo_all' : 'undo')), 'help' => __('con_labour.payments.undo_help')])@endif
</x-layouts.panel>
