{{-- M33.03 One time a service was done. Needs $log, $named (show the name of the service). Added by hand (batch 21). --}}
@php
    use App\Modules\AssetCare\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $cost = $log->costNow();
    $late = $log->due_on && $log->due_on->lt($log->done_on) ? (int) $log->due_on->diffInDays($log->done_on) : 0;
@endphp
<li @class(['py-3', 'opacity-60' => $log->isUndone()])>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="font-medium">{{ Display::date($log->done_on) }}@if ($named) · <a href="{{ route('panel.asset_services.show', $log->asset_service_id) }}" class="hover:underline">{{ $log->service->name }}</a>@endif</p>
            <p class="text-xs text-gray-500">{{ implode(' · ', array_filter([$log->value !== null ? Words::run($log->value, $log->run_kind) : null, $log->party?->name, $late > 0 && ! $log->isUndone() ? trans_choice('asset_care.log.late', $late, ['n' => Display::number($late)]) : null, $log->creator?->name])) }}</p>
            @if ($log->work)<p class="mt-1 whitespace-pre-line text-sm">{{ $log->work }}</p>@endif
            @if ($log->isUndone())<p class="mt-1 text-sm text-red-700">{{ __('asset_care.log.undone', ['reason' => $log->undo_reason]) }}</p>
            @elseif ($log->cost_paisa && $cost === 0)<p class="mt-1 text-sm text-red-700">{{ __('asset_care.log.cost_reversed') }}</p>@endif
        </div>
        @if ($log->cost_paisa)<p @class(['shrink-0 font-semibold', 'line-through text-gray-400' => $cost === 0])>{{ Money::show($log->cost_paisa) }}</p>@endif
    </div>
    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
        @if ($log->voucher && Access::allows('core.ledger.expense.view'))<a href="{{ route('panel.expenses.show', $log->voucher_id) }}" class="btn-link !px-0">{{ __('asset_care.actions.voucher', ['number' => $log->voucher->number]) }}</a>@endif
        @if ($log->document_id && Access::allows('core.document.document.view'))<a href="{{ route('panel.documents.show', $log->document_id) }}" class="btn-link !px-0">{{ __('asset_care.actions.bill') }}</a>@endif
        @if (! $log->isUndone() && Access::allows('core.asset.service.manage') && ($cost === 0 || Access::allows('core.ledger.expense.reverse')))
            <details class="w-full sm:w-auto">
                <summary class="cursor-pointer text-red-700">{{ __('asset_care.actions.undo') }}</summary>
                <form method="POST" action="{{ route('panel.asset_services.undo', $log) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>@csrf
                    <div class="min-w-[12rem] flex-1"><x-form.text name="reason" :id="'undo_'.$log->getKey()" :label="__('asset_care.fields.reason')" maxlength="200" required :help="__('asset_care.help.undo')" /></div>
                    <button type="submit" class="btn-secondary">{{ __('asset_care.actions.undo') }}</button>
                </form>
            </details>
        @endif
    </div>
</li>
