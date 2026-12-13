{{-- M07.04 One use in a list: date, kind, machine or party, work, hours and money. --}}
@php
    use App\Support\Display;
    use App\Modules\Ledger\Support\Money;
@endphp
<li>
    <a href="{{ route('panel.machine_uses.show', $use) }}" class="flex items-start justify-between gap-3 py-2.5 hover:bg-gray-50 -mx-2 px-2 rounded-lg">
        <span class="min-w-0">
            <span class="block text-sm font-medium truncate">
                {{ Display::date($use->used_on) }} · {{ __('machine_uses.options.use_kind.'.$use->use_kind) }}
                @if ($use->machine) · {{ $use->machine->label() }} @endif
            </span>
            <span class="block text-xs text-gray-500 truncate">
                {{ __('machine_uses.options.work_kind.'.$use->work_kind) }}@if ($use->work) · {{ $use->work }}@endif
                @if ($use->party) · {{ $use->party->name }} @endif
                @if ($use->hours !== null) · {{ __('machine_uses.hours_short', ['hours' => Display::quantity($use->hours)]) }} @endif
            </span>
            @if ($use->isCancelled())<span class="mt-0.5 inline-block rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('machine_uses.cancelled_badge') }}</span>@endif
        </span>
        @if ($use->isHire())
            <span class="shrink-0 text-right">
                <span @class(['block text-sm font-semibold', 'text-rose-700' => $use->use_kind === 'hire_in', 'text-emerald-700' => $use->use_kind === 'hire_out', 'line-through text-gray-400' => $use->isCancelled()])>{{ Money::show($use->amount_paisa) }}</span>
                @if ($use->duePaisa() > 0 && ! $use->isCancelled())<span class="block text-xs text-gray-500">{{ __('machine_uses.due_short', ['amount' => Money::show($use->duePaisa())]) }}</span>@endif
            </span>
        @endif
    </a>
</li>
