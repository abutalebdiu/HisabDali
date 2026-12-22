{{-- M19.07 The orders with money and the fees to tick. Needs $rows (AgentMoney::held), $fees (jobs) and $feeLabel; $rows or $fees may be empty. Added by hand (batch 17). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Support\Display;
    $ticked = old('jobs'); $off = old('fees'); $again = $errors->any() || old('way') !== null;
@endphp
@if ($rows->isNotEmpty())
    <fieldset>
        <legend class="label">{{ __('agent_money.agent.pick') }}</legend>
        <ul class="divide-y divide-gray-100">
            @foreach ($rows as $r)
                <li><label class="flex items-center gap-3 py-2 text-sm">
                    <input type="checkbox" name="jobs[]" value="{{ $r->job_id }}" class="h-5 w-5" @checked(! $again || in_array($r->job_id, (array) $ticked, true))>
                    <span class="min-w-0 flex-1"><span class="font-mono">{{ $r->number }}</span> <span @class(['text-xs', 'text-rose-700' => $r->late, 'text-gray-500' => ! $r->late])>{{ Display::digits($r->since->timezone('Asia/Dhaka')->format('d-m-Y')) }}</span></span>
                    <span class="font-medium">{{ Money::show($r->left) }}</span></label></li>
            @endforeach
        </ul>
        @error('jobs')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
@endif
@if ($fees->isNotEmpty())
    <fieldset>
        <legend class="label">{{ $feeLabel }}</legend>
        <ul class="divide-y divide-gray-100">
            @foreach ($fees as $job)
                <li><label class="flex items-center gap-3 py-2 text-sm">
                    <input type="checkbox" name="fees[]" value="{{ $job->id }}" class="h-5 w-5" @checked($again ? in_array((string) $job->id, (array) $off, true) : ($tickFees ?? true))>
                    <span class="min-w-0 flex-1"><span class="font-mono">{{ $job->order?->number }}</span> <span class="text-xs text-gray-500">{{ $job->stateLabel() }}</span></span>
                    <span class="font-medium">{{ Money::show($job->earned_paisa) }}</span></label></li>
            @endforeach
        </ul>
        @error('fees')<p class="error">{{ $message }}</p>@enderror
    </fieldset>
@endif
