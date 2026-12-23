{{-- M47.02 Where the money came to or went from: a wallet in the client's currency or an account in taka. Needs $wallets, $accounts, $cash, $label. Added by hand (batch 29). --}}
@php $now = (string) old('to', $wallets !== [] && $cash === null ? 'w:'.array_key_first($wallets) : ($cash ? 'a:'.$cash : '')); @endphp
<div><label for="to" class="label">{{ $label }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
    <select id="to" name="to" class="input"><option value="">{{ __('ui.select_one') }}</option>
        @if ($wallets !== [])<optgroup label="{{ __('free_receipts.groups.wallets') }}">@foreach ($wallets as $id => $wallet)<option value="w:{{ $id }}" @selected($now === 'w:'.$id)>{{ $wallet->label() }}</option>@endforeach</optgroup>@endif
        <optgroup label="{{ __('free_receipts.groups.accounts') }}">@foreach ($accounts as $id => $name)<option value="a:{{ $id }}" @selected($now === 'a:'.$id)>{{ $name }}</option>@endforeach</optgroup></select>
    @error('to')<p class="error">{{ $message }}</p>@enderror</div>
