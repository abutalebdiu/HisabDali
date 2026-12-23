{{--
    M10.01 Party form (PG-A37): তথ্য, ভূমিকা, আগের হিসাব (create only).
    Field rules: SRS R1 Part 3b M07.01 section 2, Part 4a M10.01 section 2.
    Batch 5 (hand-edited): unticking a role closes it (M10.04, refused while
    it has a balance or an open use); closed roles are shown to tick again;
    "বাকি ও SMS" holds the credit limit and days (M10.06) and the SMS
    choices (M10.05), for people who may edit parties.
--}}
@php
    use App\Modules\Ledger\Support\Money;
    $chosen = \App\Support\TickBox::picked('roles', (array) $selected);
    $closed = $party->exists ? array_diff($party->closedRoleKeys(), \App\Modules\Parties\Models\Party::hiddenRoles()) : [];
    $roleList = array_values(array_unique([...$offered, ...$closed]));
    $limitValue = $party->credit_limit_paisa === null ? null : Money::toTaka((int) $party->credit_limit_paisa);
@endphp

<div class="lg:col-span-2 space-y-4">
    <section class="card" aria-labelledby="info-title">
        <h2 id="info-title" class="font-semibold mb-3">{{ __('parties.section_info') }}</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.text name="name" :label="__('parties.fields.name')" :value="$party->name" required maxlength="100" :help="__('parties.help.name')" />
            <x-form.mobile name="mobile" :label="__('parties.fields.mobile')" :value="$party->mobile ? substr($party->mobile, 3) : null" :help="__('parties.help.mobile')" />
            <x-form.text name="village" :label="__('parties.fields.village')" :value="$party->village" maxlength="100" />
            <x-form.text name="trade_name" :label="__('parties.fields.trade_name')" :value="$party->trade_name" maxlength="100" :help="__('parties.help.trade_name')" />
            <div class="sm:col-span-2">
                <x-form.text name="address" :label="__('parties.fields.address')" :value="$party->address" maxlength="250" />
            </div>
            <div class="sm:col-span-2">
                <x-form.textarea name="notes" :label="__('parties.fields.notes')" :value="$party->notes" maxlength="500" rows="2" />
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="role-title">
        <h2 id="role-title" class="font-semibold">{{ __('parties.fields.roles') }} <span class="text-red-600">*</span></h2>
        <p class="help !mt-0 mb-3">{{ __('parties.help.roles') }}</p>
        {{ \App\Support\TickBox::mark('roles') }}
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
            @foreach ($roleList as $key)
                <label class="cursor-pointer">
                    <input type="checkbox" name="roles[]" value="{{ $key }}" class="peer sr-only" @checked(in_array($key, $chosen, true))>
                    <span class="flex items-start gap-2 rounded-xl border-2 border-gray-200 p-3 text-sm peer-checked:border-emerald-600 peer-checked:bg-emerald-50 h-full">
                        <span class="font-medium">{{ __('parties.roles.'.$key) }}<span class="block text-xs font-normal text-gray-500">{{ in_array($key, $closed, true) ? __('parties.role.closed_tick') : __('parties.role_help.'.$key) }}</span></span>
                    </span>
                </label>
            @endforeach
        </div>
        @error('roles')<p class="error">{{ $message }}</p>@enderror
        @error('roles.*')<p class="error">{{ $message }}</p>@enderror
        @if ($party->exists)<p class="help">{{ __('parties.role.untick_help') }}</p>@endif
    </section>

    @allowed('core.party.party.update')
        <section class="card" aria-labelledby="credit-title">
            <h2 id="credit-title" class="font-semibold">{{ __('parties.section_credit') }}</h2>
            <p class="help !mt-0 mb-3">{{ __('parties.help.credit') }}</p>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="credit_limit" :label="__('parties.fields.credit_limit')" :value="$limitValue" :decimals="2" :help="__('parties.help.credit_limit')" />
                <x-form.number name="credit_days" :label="__('parties.fields.credit_days')" :value="$party->credit_days" :decimals="0" :help="__('parties.help.credit_days')" />
            </div>
            <div class="grid gap-2 sm:grid-cols-2 mt-2">
                <x-form.checkbox name="sms_statement" :label="__('parties.fields.sms_statement')" :checked="$party->exists ? (bool) $party->sms_statement : true" :help="__('parties.help.sms_statement')" />
                <x-form.checkbox name="sms_opt_out" :label="__('parties.fields.sms_opt_out')" :checked="(bool) $party->sms_opt_out" :help="__('parties.help.sms_opt_out')" />
            </div>
        </section>
    @endallowed

    @if (! $party->exists)
        <section class="card" aria-labelledby="opening-title">
            <h2 id="opening-title" class="font-semibold">{{ __('parties.section_opening') }}</h2>
            <p class="help !mt-0 mb-3">{{ __('parties.help.opening') }}</p>
            <fieldset class="mb-3">
                <legend class="label">{{ __('parties.fields.opening_side') }}</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['receive', 'pay'] as $side)
                        <label class="cursor-pointer">
                            <input type="radio" name="opening_side" value="{{ $side }}" class="peer sr-only" @checked(old('opening_side') === $side)>
                            <span @class(['block rounded-xl border-2 border-gray-200 p-3 text-sm', 'peer-checked:border-emerald-600 peer-checked:bg-emerald-50' => $side === 'receive', 'peer-checked:border-rose-500 peer-checked:bg-rose-50' => $side === 'pay'])>
                                <span class="font-medium">{{ __('parties.'.$side) }}</span>
                                <span class="block text-xs text-gray-500">{{ __('parties.side_help.'.$side) }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                @error('opening_side')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="opening_amount" :label="__('parties.fields.opening_amount')" :decimals="2" :help="__('parties.help.opening_amount')" />
                <x-form.text type="date" name="opening_date" :label="__('parties.fields.opening_date')" :value="now('Asia/Dhaka')->toDateString()" :max="now('Asia/Dhaka')->toDateString()" />
                <div class="sm:col-span-2">
                    <x-form.text name="opening_note" :label="__('parties.fields.opening_note')" :value="__('parties.opening_note_default')" maxlength="200" />
                </div>
            </div>
        </section>
    @endif

    <div class="flex flex-wrap gap-2">
        <button type="submit" class="btn-primary">{{ __('parties.save') }}</button>
        <a href="{{ $party->exists ? route('panel.parties.show', $party) : route('panel.parties.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a>
    </div>
</div>

<aside class="card h-fit text-sm text-gray-600">
    <h2 class="font-semibold text-gray-900">{{ __('parties.tips_title') }}</h2>
    <ul class="mt-2 list-disc pl-5 space-y-1.5">
        @foreach (__('parties.tips') as $tip)
            <li>{{ $tip }}</li>
        @endforeach
    </ul>
</aside>
