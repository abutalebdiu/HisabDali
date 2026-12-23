{{-- M45.05 What will not come back is a cost. Needs $project, $kind (retention, security), $security, $held, $today. Added by hand (batch 28). --}}
<form method="POST" action="{{ route('panel.con_bills.lose', $project) }}" class="mt-3 grid max-w-lg gap-3" novalidate>@csrf
    <input type="hidden" name="form_key" value="{{ old('form_key', (string) Str::uuid()) }}"><input type="hidden" name="kind" value="{{ $kind }}">@if ($security)<input type="hidden" name="security_id" value="{{ $security->getKey() }}">@endif
    <p class="text-sm text-gray-600">{{ __('con_bills.security.lose_help') }} {{ __('con_bills.money.held_now', ['amount' => \App\Modules\Ledger\Support\Money::show($held)]) }}</p>
    @foreach (['form', 'form_key', 'security_id'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
    <x-form.number name="amount" :label="__('con_bills.fields.amount')" required /><x-form.date name="day" id="lose_day" :label="__('con_bills.fields.day')" :value="$today" :max="$today" required /><x-form.text name="why" id="lose_why" :label="__('con_bills.fields.why')" maxlength="200" required />
    <div><button type="submit" class="btn-danger">{{ __('con_bills.security.lose_save') }}</button></div>
</form>
