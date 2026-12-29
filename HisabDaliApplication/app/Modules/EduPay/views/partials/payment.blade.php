{{-- M74.04 One time money was given. Needs $p (with teacher, account, voucher), $named (with the name of the teacher), $mayUndo. Added by hand (batch 44). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<li class="py-2"><div class="flex justify-between gap-3"><span class="min-w-0"><span class="font-medium">{{ Display::date($p->paid_on) }}</span>@if ($named) · <a href="{{ route('panel.coaching_pay.teacher', $p->teacher_id) }}" class="font-medium hover:underline">{{ $p->teacher->name() }}</a>@endif
    <span class="block text-gray-600">{{ implode(' · ', array_filter([$p->account?->label(), $p->reference])) }}</span>
    @if ($p->stands())<a href="{{ route('panel.coaching_pay.payment', $p) }}" class="btn-link !px-0">{{ __('edu_pay.buttons.receipt') }}</a>@else<span class="block text-red-700">{{ __('edu_pay.undone') }}</span>@endif</span>
    <span @class(['shrink-0 font-semibold tabular-nums', 'text-gray-400 line-through' => ! $p->stands()])>{{ Money::show($p->amount_paisa) }}</span></div>
    @if ($mayUndo && $p->stands())@include('edu_pay::partials.undo', ['action' => route('panel.coaching_pay.payment.undo', $p), 'title' => __('edu_pay.buttons.undo_pay'), 'id' => $p->getKey()])@endif</li>
