{{-- M77.02 From where money is given back, when some has to go back. Needs $accounts, $account, $key, $words. Added by hand (batch 45). --}}
<input type="hidden" name="form_key" value="{{ $key }}">
<div><label class="label">{{ $words }}<select name="account_id" class="input mt-1">@foreach ($accounts as $id => $name)<option value="{{ $id }}" @selected((string) $id === (string) $account)>{{ $name }}</option>@endforeach</select></label></div>
