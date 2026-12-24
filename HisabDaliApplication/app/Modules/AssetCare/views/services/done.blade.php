{{-- M33.03 Writing down that a service was done. Needs $service, $at, $kind, $meter, $parties, $mayCost, $mayPaper, $headings, $heading, $payments, $payment, $formKey. Added by hand (batch 21). --}}
@php use App\Modules\AssetCare\Support\Words; use App\Support\Display; use Illuminate\Support\Carbon; $today = now('Asia/Dhaka')->toDateString(); @endphp
<x-layouts.panel :title="$service->name">
    <a href="{{ route('panel.asset_services.show', $service) }}" class="btn-link !px-0">← {{ $service->name }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $service->name }}</h1>
    <p class="mb-4 text-sm text-gray-600">{{ $service->asset->label() }}@foreach (Words::due($service, $at) as $line) · {{ $line }}@endforeach</p>
    <form method="POST" action="{{ route('panel.asset_services.done.store', $service) }}" enctype="multipart/form-data" class="card max-w-3xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @error('form_key')<p class="error">{{ $message }}</p>@enderror
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.date name="done_on" :label="__('asset_care.fields.done_on')" :value="$today" :max="$today" required />
            @if ($kind)
                <x-form.number name="value" :label="__('asset_care.fields.value').' ('.__('asset_care.kinds.'.$kind).')'" :decimals="1" :attributes="new \Illuminate\View\ComponentAttributeBag($service->every_run !== null ? ['required' => true] : [])"
                    :help="$meter ? __('asset_care.help.value', ['value' => Display::quantity($meter['value']), 'unit' => __('asset_care.kinds.'.$kind), 'day' => Display::date(Carbon::parse($meter['on']))]) : null" />
            @endif
            <x-form.textarea name="work" :label="__('asset_care.fields.work')" maxlength="500" />
            <x-form.select name="party_id" :label="__('asset_care.fields.party_id')" :options="$parties" :value="$service->party_id" :help="$mayCost ? __('asset_care.help.due') : null" />
        </div>
        @if ($mayCost)
            <fieldset class="rounded-lg border border-gray-200 p-3">
                <legend class="px-1 text-sm font-medium text-gray-700">{{ __('asset_care.fields.cost') }}</legend>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.number name="cost" :label="__('asset_care.fields.cost')" :help="__('asset_care.help.cost')" />
                    <x-form.select name="account_id" :label="__('asset_care.fields.account_id')" :options="$headings" :value="$heading" />
                    <div><span class="label">{{ __('asset_care.fields.pay') }}</span><div class="flex flex-wrap gap-4 py-2 text-sm">@foreach (['now', 'due'] as $pay)<label class="flex items-center gap-2"><input type="radio" name="pay" value="{{ $pay }}" class="h-5 w-5" @checked(old('pay', 'now') === $pay)> {{ __('asset_care.pays.'.$pay) }}</label>@endforeach</div>@error('pay')<p class="error">{{ $message }}</p>@enderror</div>
                    <x-form.select name="payment_account_id" :label="__('asset_care.fields.payment_account_id')" :options="$payments" :value="$payment" />
                    @include('funds::partials.pick')
                </div>
            </fieldset>
        @endif
        @if ($mayPaper)
            <div><label for="paper" class="label">{{ __('asset_care.fields.paper') }}</label><input type="file" id="paper" name="paper" accept="image/jpeg,image/png,image/webp,application/pdf" class="input"><p class="help">{{ __('asset_care.help.paper') }}</p>@error('paper')<p class="error">{{ $message }}</p>@enderror</div>
        @endif
        <button type="submit" class="btn-primary">{{ __('asset_care.actions.save_done') }}</button>
    </form>
</x-layouts.panel>
