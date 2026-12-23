{{-- M37.06 The money of an incident: every sum with its voucher and how to take it back, and the forms for a cost, the driver's part and money that came back. Needs what show has. Added by hand (batch 24). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\VehicleIncidents\Models\VehicleIncidentMoney; use App\Modules\Vouchers\Support\VoucherAccess; use App\Modules\Vouchers\Support\VoucherSettings; use App\Support\Display; use Illuminate\Support\Str;
    $m = fn (string $key, array $with = []) => __('vehicle_incidents.money.'.$key, $with);
    $range = VoucherSettings::range('reason');
    $firstCost = $incident->isFine() ? 'fine' : 'repair';
@endphp
<section class="card scroll-mt-4" id="money" aria-labelledby="money-title">
    <h2 id="money-title" class="mb-1 font-semibold">{{ __('vehicle_incidents.parts.money') }}</h2>
    @error('reason')<p class="error" role="alert">{{ $message }}</p>@enderror
    @if ($incident->money->isEmpty())<p class="text-sm text-gray-600">{{ $m('none') }}</p>
    @else
        <ul class="divide-y divide-gray-100 text-sm">
            @foreach ($incident->money as $line)
                @php $counts = $line->counts(); $share = $shares->get((string) $line->getKey()); @endphp
                <li class="py-2">
                    <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                        <span class="font-medium">{{ $m('lines.'.$line->kind) }}@if ($line->kind === 'cost'): {{ __('vehicle_incidents.costs.'.$line->what) }}@elseif ($line->kind === 'recovery'): {{ __('vehicle_incidents.sources.'.$line->what) }}@endif</span>
                        <span @class(['font-semibold', 'text-gray-400 line-through' => ! $counts, 'text-emerald-700' => $counts && $line->kind !== 'cost'])>{{ Money::show($line->amount_paisa) }}</span>
                    </div>
                    <p class="text-gray-600">{{ Display::date($line->day) }}@if ($line->kind === 'cost') · {{ $line->voucher->duePaisa() > 0 ? $m('due_to', ['name' => $line->party?->name]) : $m('paid') }}@elseif ($line->party) · {{ $line->party->name }}@endif @if ($line->note) · {{ $line->note }}@endif</p>
                    @if ($counts && $share)<p @class(['text-xs', 'text-rose-700' => $share['left'] > 0, 'text-emerald-700' => $share['left'] === 0])>{{ $share['left'] > 0 ? $m('left', ['amount' => Money::show($share['left'])]) : $m('share_paid') }}</p>@endif
                    <p class="text-xs text-gray-500">{{ $line->creator?->name }}@if (VoucherAccess::canView($line->voucher->voucher_type)) · <a href="{{ route('panel.vouchers.show', $line->voucher_id) }}" class="underline">{{ $m('voucher', ['number' => $line->voucher->number]) }}</a>@endif @if (! $counts) · {{ $m('reversed') }}: {{ $line->voucher->reversal_reason }}@endif</p>
                    @if ($counts && ($line->kind === 'share' ? $charge : $manage))
                        @if ($blocked)<p class="text-xs text-gray-500">{{ $blocked }}</p>
                        @else
                            <details class="mt-1" @if (old('line') === (string) $line->getKey()) open @endif><summary class="cursor-pointer text-xs text-red-700">{{ $m('reverse') }}</summary>
                                <form method="POST" action="{{ route('panel.vehicle_incidents.money.reverse', [$incident, $line]) }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>
                                    @csrf
                                    <input type="hidden" name="line" value="{{ $line->getKey() }}">
                                    @if ($line->kind === 'share')<p class="help w-full">{{ $m('reverse_share_help') }}</p>@endif
                                    <input type="text" name="reason" value="{{ old('line') === (string) $line->getKey() ? old('reason') : '' }}" class="input max-w-md flex-1" placeholder="{{ __('vehicle_incidents.fields.reason') }}" aria-label="{{ __('vehicle_incidents.fields.reason') }}" minlength="{{ $range[0] }}" maxlength="{{ $range[1] }}" required>
                                    <button type="submit" class="btn-danger">{{ $m('reverse') }}</button>
                                </form>
                            </details>
                        @endif
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</section>

@if ($incident->isOpen() && $manage)
    @php $box = fn (array $names) => $errors->hasAny($names); @endphp
    <details class="card scroll-mt-4" id="cost" @if ($sums['cost'] === 0 || $box(['cost_amount', 'cost_what', 'cost_day', 'cost_pay', 'cost_account_id', 'cost_party_id', 'cost_note', 'cost_key'])) open @endif>
        <summary class="cursor-pointer font-semibold">{{ $m('cost') }}</summary>
        <p class="help">{{ $m('cost_help') }}</p>
        <form method="POST" action="{{ route('panel.vehicle_incidents.cost', $incident) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
            @csrf
            <input type="hidden" name="cost_key" value="{{ old('cost_key') ?? Str::uuid() }}">
            <x-form.select name="cost_what" :label="__('vehicle_incidents.fields.cost_what')" :options="__('vehicle_incidents.costs')" :value="$firstCost" required />
            <x-form.number name="cost_amount" :label="__('vehicle_incidents.fields.cost_amount')" :value="$incident->isFine() && $sums['cost'] === 0 && $incident->expected_paisa ? $incident->expected_paisa / 100 : null" required />
            <x-form.date name="cost_day" :label="__('vehicle_incidents.fields.cost_day')" :value="$today" min="{{ $incident->day->toDateString() }}" max="{{ $today }}" required />
            <fieldset><legend class="label">{{ __('vehicle_incidents.fields.cost_pay') }}</legend><div class="flex flex-wrap gap-4 text-sm">@foreach (['now', 'due'] as $key)<label class="flex min-h-11 items-center gap-2"><input type="radio" name="cost_pay" value="{{ $key }}" class="h-5 w-5" @checked(old('cost_pay', 'now') === $key)> {{ __('vehicle_incidents.pays.'.$key) }}</label>@endforeach</div>@error('cost_pay')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <x-form.select name="cost_account_id" :label="__('vehicle_incidents.fields.cost_account_id')" :options="$accounts" :value="$cash" />
            <x-form.select name="cost_party_id" :label="__('vehicle_incidents.fields.cost_party_id')" :options="$parties" />
            <div class="sm:col-span-2"><x-form.text name="cost_note" :label="__('vehicle_incidents.fields.cost_note')" maxlength="200" /></div>
            <label class="flex min-h-11 items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="cost_over" value="1" class="h-5 w-5" @checked($errors->any() ? (bool) old('cost_over') : $incident->isFine())> {{ $m('over') }}</label>
            <div><button type="submit" class="btn-primary">{{ __('vehicle_incidents.actions.save') }}</button>@error('cost_key')<p class="error">{{ $message }}</p>@enderror</div>
        </form>
    </details>
@endif

@if ($incident->isOpen() && $charge)
    <details class="card scroll-mt-4" id="share" @if ($errors->hasAny(['share_amount', 'share_day', 'share_note', 'share_key'])) open @endif>
        <summary class="cursor-pointer font-semibold">{{ $m('share') }}</summary>
        <p class="help">{{ $m('share_help') }}</p>
        @php $why = match (true) { $incident->driver === null => 'share_no_driver', $sums['cost'] === 0 => 'share_no_cost', $sums['own'] <= 0 => 'share_full', default => null }; @endphp
        @if ($why)<p class="mt-2 text-sm text-gray-700">{{ $m($why) }}</p>
        @else
            <form method="POST" action="{{ route('panel.vehicle_incidents.share', $incident) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                @csrf
                <input type="hidden" name="share_key" value="{{ old('share_key') ?? Str::uuid() }}">
                <x-form.number name="share_amount" :label="__('vehicle_incidents.fields.share_amount').' ('.$incident->driver->displayName().')'" :help="$m('share_most', ['amount' => Money::show($sums['own'])])" required />
                <x-form.date name="share_day" :label="__('vehicle_incidents.fields.share_day')" :value="$today" min="{{ $incident->day->toDateString() }}" max="{{ $today }}" required />
                <div class="sm:col-span-2"><x-form.text name="share_note" :label="__('vehicle_incidents.fields.share_note')" maxlength="200" required /></div>
                <div><button type="submit" class="btn-primary">{{ __('vehicle_incidents.actions.save') }}</button>@error('share_key')<p class="error">{{ $message }}</p>@enderror</div>
            </form>
        @endif
    </details>
@endif

@if ($incident->isOpen() && $manage && $sums['cost'] > 0)
    <details class="card scroll-mt-4" id="back" @if ($errors->hasAny(['back_amount', 'back_what', 'back_day', 'back_account_id', 'back_party_id', 'back_note', 'back_key'])) open @endif>
        <summary class="cursor-pointer font-semibold">{{ $m('back') }}</summary>
        <p class="help">{{ $m('back_help') }}</p>
        <form method="POST" action="{{ route('panel.vehicle_incidents.recovery', $incident) }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
            @csrf
            <input type="hidden" name="back_key" value="{{ old('back_key') ?? Str::uuid() }}">
            <x-form.select name="back_what" :label="__('vehicle_incidents.fields.back_what')" :options="__('vehicle_incidents.sources')" :value="$incident->insurance === 'agreed' ? 'insurer' : 'other_side'" required />
            <x-form.number name="back_amount" :label="__('vehicle_incidents.fields.back_amount')" required />
            <x-form.date name="back_day" :label="__('vehicle_incidents.fields.back_day')" :value="$today" min="{{ $incident->day->toDateString() }}" max="{{ $today }}" required />
            <x-form.select name="back_account_id" :label="__('vehicle_incidents.fields.back_account_id')" :options="$accounts" :value="$cash" required />
            <x-form.select name="back_party_id" :label="__('vehicle_incidents.fields.back_party_id')" :options="$parties" />
            <x-form.text name="back_note" :label="__('vehicle_incidents.fields.back_note')" maxlength="200" />
            <div><button type="submit" class="btn-primary">{{ __('vehicle_incidents.actions.save') }}</button>@error('back_key')<p class="error">{{ $message }}</p>@enderror</div>
        </form>
    </details>
@endif
