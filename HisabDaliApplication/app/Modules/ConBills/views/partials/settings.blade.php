{{-- M45.05 On the contractor's page of rules: what the accountant decided on VAT and tax taken off, and the notices. A form of its own. Needs nothing. Added by hand (batch 28). --}}
@allowed('service.contractor.money.manage')
@php $own = \App\Modules\ConBills\Support\BillSettings::of(\App\Support\Access\CurrentBusiness::get()); @endphp
<form method="POST" action="{{ route('panel.con_bills.settings.save') }}" id="bill-rules" class="card space-y-4" novalidate>@csrf @method('PUT')
    <div><h2 class="font-semibold">{{ __('con_bills.settings.title') }}</h2><p class="help">{{ __('con_bills.settings.help') }}</p></div>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach (['bill_vat_as', 'bill_tax_as'] as $box)
            @php $now = (string) old($box, $own[$box] ?? ''); @endphp
            <fieldset><legend class="label">{{ __('con_bills.settings.'.$box) }}</legend>
                @foreach (['' => 'none', 'apart' => 'apart', 'cost' => 'cost'] as $value => $word)<label class="flex items-center gap-2 py-1 text-sm"><input type="radio" name="{{ $box }}" value="{{ $value }}" @checked($now === $value) class="size-4 text-emerald-600">{{ __('con_bills.settings.ways.'.$word) }}</label>@endforeach
                @error($box)<p class="error">{{ $message }}</p>@enderror</fieldset>
        @endforeach
    </div>
    <x-form.checkbox name="security_notice" :label="__('con_bills.settings.security_notice')" :checked="$own['security_notice']" />
    <div class="max-w-sm"><x-form.number name="guarantee_days" :decimals="0" :label="__('con_bills.settings.guarantee_days')" :value="$own['guarantee_days']" :help="__('con_bills.settings.notice_help')" required /></div>
    <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
</form>
@endallowed
