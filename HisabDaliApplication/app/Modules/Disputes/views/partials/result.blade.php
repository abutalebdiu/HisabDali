{{-- M20.02 What is wanted, what was decided and what came of it, in the same words for every side. Needs $dispute. Added by hand (batch 16). --}}
@php
    use App\Modules\Disputes\Models\Dispute; use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $time = fn ($at) => $at ? Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i')) : '—';
@endphp
<dl class="space-y-2 text-sm">
    <div><dt class="text-gray-500">{{ __('dispute.from') }}</dt><dd>{{ __('dispute.sources.'.$dispute->source) }}@if ($dispute->orderReturn) <span class="font-mono">{{ $dispute->orderReturn->number }}</span>@endif</dd></div>
    <div><dt class="text-gray-500">{{ __('dispute.fields.wants') }}</dt><dd class="font-medium">{{ $dispute->wantsLabel() }}</dd>
        @if ($dispute->wants === Dispute::RETURN)
            <dd class="text-gray-600">
                @if ($dispute->orderReturn)
                    @foreach ($dispute->orderReturn->lines as $line){{ $line->line?->title() }}, {{ $line->qtyText() }}@if (! $loop->last) · @endif @endforeach
                @else
                    @foreach ($dispute->order->lines as $line)@if (isset($dispute->lines[(string) $line->id])){{ $line->title() }}, {{ $line->qtyText(App\Modules\Stock\Support\Num::format((int) $dispute->lines[(string) $line->id], 3)) }} @endif @endforeach
                @endif
            </dd>
        @endif
    </div>
    @if ($dispute->state === Dispute::SELLER)<div><dt class="text-gray-500">{{ __('dispute.answer_by') }}</dt><dd>{{ $time($dispute->answer_by) }}</dd></div>@endif
    @if ($dispute->waitsForSupport())<div><dt class="text-gray-500">{{ __('dispute.decide_by') }}</dt><dd @class(['font-medium text-rose-700' => $dispute->isLate()])>{{ $time($dispute->decide_by) }}</dd></div>@endif
    @if ($dispute->first_decision)
        <div><dt class="text-gray-500">{{ __('dispute.first_decision') }}</dt><dd>{{ Dispute::words($dispute->first_decision, (int) $dispute->first_paisa) }}</dd><dd class="break-words text-gray-600">{{ $dispute->first_note }}</dd></div>
    @endif
    @if ($dispute->decision && $dispute->state !== Dispute::APPEAL)
        <div class="rounded-xl bg-emerald-50 px-4 py-3 text-emerald-900"><dt>{{ __('dispute.decided_by.'.$dispute->decided_side) }}</dt><dd class="font-semibold">{{ $dispute->decisionLabel() }}</dd>
            @if ($dispute->decision_note)<dd class="mt-1 whitespace-pre-line break-words">{{ $dispute->decision_note }}</dd>@endif
            @if ($dispute->decision === Dispute::RETURN)<dd class="mt-1">{{ __('dispute.way_back.'.$dispute->way_back_by) }}</dd>@endif</div>
    @endif
    @if ($dispute->state === Dispute::DECIDED)<div><dt class="text-gray-500">{{ __('dispute.appeal_by') }}</dt><dd>{{ $time($dispute->appeal_by) }}</dd></div>@endif
    @if ($dispute->money_by)<div><dt class="text-gray-500">{{ __('dispute.given') }}</dt><dd class="font-semibold">{{ Money::show($dispute->given_paisa) }}</dd><dd class="text-gray-600">{{ __('dispute.money_by.'.$dispute->money_by) }}</dd></div>@endif
    @if ($dispute->state === Dispute::PAYING)<div><dt class="text-gray-500">{{ __('dispute.pay_by') }}</dt><dd @class(['font-medium text-rose-700' => $dispute->isLate()])>{{ $time($dispute->pay_by) }}</dd></div>@endif
    @if ($dispute->paid_at)<div><dt class="text-gray-500">{{ __('dispute.paid') }}</dt><dd>{{ __('dispute.how.'.$dispute->paid_how) }}@if ($dispute->paid_ref) · <span class="font-mono">{{ $dispute->paid_ref }}</span>@endif · {{ Display::date($dispute->paid_on) }}</dd></div>@endif
    @if ($dispute->closed_how)<div><dt class="text-gray-500">{{ $time($dispute->closed_at) }}</dt><dd>{{ __('dispute.ends.'.$dispute->closed_how) }}</dd></div>@endif
</dl>
