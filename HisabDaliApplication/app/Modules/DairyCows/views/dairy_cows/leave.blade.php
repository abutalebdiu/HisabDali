{{-- M58.01 A cow leaves: first what happened, then the few fields of that. Needs $home (route names of the farm; batch 36), $cow, $how, $hows, $today, $formKey, $parties, $mayParty, $payments, $payment, $wait. Added by hand (batch 35). --}}
@php use App\Modules\LivestockBooks\Support\Waiting; $name = $cow->asset->name; @endphp
<x-layouts.panel :title="__('dairy_cows.leave.title')">
    <a href="{{ route($home.'.show', $cow) }}" class="btn-link !px-0">← {{ $name }}</a>
    <h1 class="mb-3 text-xl font-semibold">{{ __('dairy_cows.leave.pick', ['name' => $name]) }}</h1>
    <nav class="mb-4 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-4" aria-label="{{ __('dairy_cows.fields.how') }}">@foreach ($hows as $h)<a href="{{ route($home.'.leave', [$cow, 'how' => $h]) }}" @if ($h === $how) aria-current="true" @endif @class(['flex min-h-12 items-center justify-center rounded-xl border px-2 py-3 text-center text-sm font-medium', 'border-emerald-600 bg-emerald-50 text-emerald-800' => $h === $how, 'border-gray-200 bg-white' => $h !== $how])>{{ __('dairy_cows.leave.hows.'.$h) }}</a>@endforeach</nav>
    @if ($how !== null)
        @php $waits = $wait !== [] || $errors->has('wait_ok') || $errors->has('wait_reason') || old('wait_ok'); @endphp
        <form method="POST" action="{{ route($home.'.leave.store', $cow) }}" class="max-w-3xl space-y-4" novalidate>@csrf
            <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}"><input type="hidden" name="how" value="{{ $how }}">
            @foreach (['form', 'form_key', 'how'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($waits)<div class="card space-y-3 border-red-300" role="alert"><p class="text-sm text-red-800">{{ $wait !== [] ? __('dairy_cows.leave.wait', ['who' => Waiting::text($wait)]) : $errors->first('wait_ok') }}</p>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="wait_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('wait_ok'))> {{ __('dairy_cows.fields.wait_ok') }}</label><x-form.text name="wait_reason" :label="__('dairy_cows.fields.wait_reason')" maxlength="200" /></div>@endif
            <section class="card grid gap-4 sm:grid-cols-2">
                <x-form.date name="done_on" :label="__('dairy_cows.fields.done_on')" :value="$today" :max="$today" required />
                @if ($how === 'sold')<x-form.number name="price" :label="__('dairy_cows.fields.price')" required />@endif
                @if ($how === 'eaten')<x-form.number name="worth" :label="__('dairy_cows.fields.worth')" :help="__('dairy_cows.help.worth')" />@endif
                @if ($how === 'died')<x-form.text name="cause" :label="__('dairy_cows.fields.cause')" maxlength="200" :help="__('dairy_cows.help.died')" />@else<x-form.number name="kg" :label="__('dairy_cows.fields.kg')" :decimals="1" />@endif
                @if (in_array($how, ['sold', 'given'], true))<x-form.select name="party_id" :label="__('dairy_cows.fields.'.($how === 'sold' ? 'buyer_id' : 'given_to'))" :options="$parties" :help="$how === 'sold' ? __('dairy_cows.help.party') : null" />@if ($mayParty)<x-form.text name="party_name" :label="__('dairy_cows.fields.party_name')" maxlength="100" />@endif @endif
            </section>
            @if ($how === 'sold')<section class="card space-y-3">@include('dairy_cows::partials.radios', ['name' => 'pay', 'label' => __('dairy_cows.fields.pay'), 'options' => (array) __('dairy_cows.takes'), 'value' => 'now'])
                <div class="grid gap-3 sm:grid-cols-2"><x-form.number name="paid" :label="__('dairy_cows.fields.took')" /><x-form.select name="payment_account_id" :label="__('dairy_cows.fields.payment_account_id_in')" :options="$payments" :value="$payment" /><x-form.number name="transport" :label="__('dairy_cows.fields.transport')" /></div></section>@endif
            <section class="card"><x-form.text name="notes" :label="__('dairy_cows.fields.notes')" maxlength="300" /></section>
            @if ($how === 'died')<p class="help">{{ __('dairy_cows.help.sick_dead') }}</p>@endif
            <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('dairy_cows.leave.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
