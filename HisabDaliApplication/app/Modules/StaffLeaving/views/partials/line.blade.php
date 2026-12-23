{{-- M79.11 One sum of a settlement: what it is, how it came about, and changing it. Needs $line, $leaving, $may. Added by hand (batch 26). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\StaffLeaving\Support\Say; use App\Support\Display;
    // Only the form that came back shows what was typed.
    $mine = old('line') === (string) $line->id;
@endphp
<li class="py-3">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0"><p @class(['font-medium', 'text-gray-500' => ! $line->included])>{{ Say::name($line) }}@unless ($line->included) <span class="text-xs font-normal">({{ __('staff_leaving.show.left_out') }})</span>@endunless</p>
            @foreach (Say::how($line) as $part)<p class="text-xs text-gray-600">{{ $part }}</p>@endforeach
            @if ($line->by_hand && ! $line->isOwn())<p class="mt-1 text-xs text-amber-900">{{ __('staff_leaving.show.proposed', ['amount' => $line->proposed_paisa === null ? __('staff_leaving.show.unknown') : Money::show($line->proposed_paisa)]) }}. {{ __('staff_leaving.show.changed', ['reason' => $line->reason, 'name' => $line->changer?->name ?? '—']) }}</p>@endif
            @if ($leaving->isOpen() && $line->key === 'wages' && ! $line->included && ! $line->by_hand)<p class="mt-1 text-xs text-amber-900">{{ __('staff_leaving.show.wages_open', ['month' => \App\Modules\Hr\Support\MonthClose::label((string) $line->how['month'])]) }}</p>@endif
        </div>
        <p @class(['whitespace-nowrap font-semibold', 'text-gray-400 line-through' => ! $line->included])>{{ $line->side === 'earn' ? '' : '−' }}{{ Money::show($line->amount_paisa) }}</p>
    </div>
    @if ($may)
        <details class="mt-1" @if ($mine) open @endif><summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('staff_leaving.show.edit') }}</summary>
            <form method="POST" action="{{ route('panel.staff_leaving.change', [$leaving, $line]) }}" class="mt-2 grid gap-3 sm:grid-cols-2" novalidate>@csrf @method('PUT')<input type="hidden" name="line" value="{{ $line->id }}">
                <div><label for="amount_{{ $line->id }}" class="label">{{ __('staff_leaving.fields.amount') }}</label><input type="text" inputmode="decimal" autocomplete="off" id="amount_{{ $line->id }}" name="amount" value="{{ $mine ? old('amount') : Display::number(Money::toTaka($line->amount_paisa)) }}" class="input">@if ($mine) @error('amount')<p class="error">{{ $message }}</p>@enderror @endif</div>
                <div><label for="reason_{{ $line->id }}" class="label">{{ __('staff_leaving.fields.reason') }}</label><input type="text" id="reason_{{ $line->id }}" name="reason" maxlength="200" value="{{ $mine ? old('reason') : ($line->isOwn() ? $line->getAttribute('name') : $line->reason) }}" class="input">@if ($mine) @error('reason')<p class="error">{{ $message }}</p>@enderror @endif<p class="help">{{ __('staff_leaving.show.reason_help') }}</p></div>
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="included" value="1" class="h-5 w-5 rounded border-gray-300" @checked($mine ? (bool) old('included') : $line->included)> {{ __('staff_leaving.fields.included') }}</label>
                @if ($mine) @error('included')<p class="error">{{ $message }}</p>@enderror @endif
                <div class="flex flex-wrap gap-2 sm:col-span-2"><button type="submit" class="btn-secondary">{{ __('staff_leaving.show.save') }}</button></div>
            </form>
            @if ($line->isOwn())<form method="POST" action="{{ route('panel.staff_leaving.remove', [$leaving, $line]) }}" class="mt-2">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 text-red-700">{{ __('staff_leaving.show.remove') }}</button></form>@endif
        </details>
    @endif
</li>
