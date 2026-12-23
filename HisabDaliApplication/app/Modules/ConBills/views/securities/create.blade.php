{{-- M45.05 Security is given: money or a bank guarantee (/panel/con_bills/securities/create). Needs what ConSecurityController::create() gives. Added by hand (batch 28). --}}
@php use App\Modules\ConBills\Models\ConSecurity; @endphp
<x-layouts.panel :title="__('con_bills.security.new')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.con_bills.securities') }}" class="btn-link !px-0">← {{ __('con_bills.security.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('con_bills.security.new') }}</h1>
    <form method="POST" action="{{ route('panel.con_bills.securities.store') }}" class="card max-w-2xl space-y-3" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @foreach (['form_key'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <x-form.select name="project_id" :label="__('con_bills.security.fields.project_id')" :options="$projects" :value="$project?->getKey()" :help="__('con_bills.security.create_help')" required />
        <div class="grid gap-3 sm:grid-cols-2">
            @foreach (['kind' => ConSecurity::KINDS, 'form' => ConSecurity::FORMS] as $box => $all)<fieldset><legend class="label">{{ __('con_bills.security.fields.'.$box) }}</legend>@foreach ($all as $i => $one)<label class="flex items-center gap-2 py-1"><input type="radio" name="{{ $box }}" value="{{ $one }}" class="size-4 text-emerald-600" @checked(old($box, $all[0]) === $one)>{{ __('con_bills.security.'.$box.'s.'.$one) }}</label>@endforeach @error($box)<p class="error">{{ $message }}</p>@enderror</fieldset>@endforeach
            <x-form.number name="amount" :label="__('con_bills.security.fields.amount')" required /><x-form.select name="account_id" :label="__('con_bills.security.fields.account_id')" :options="$accounts" :value="$cash" />
            <x-form.date name="given_on" :label="__('con_bills.security.fields.given_on')" :value="$today" :max="$today" required /><x-form.date name="ends_on" :label="__('con_bills.security.fields.ends_on')" />
            <x-form.text name="bank" :label="__('con_bills.security.fields.bank')" maxlength="100" /><x-form.text name="number" :label="__('con_bills.security.fields.number')" maxlength="80" />
        </div>
        <x-form.text name="note" :label="__('con_bills.security.fields.note')" maxlength="300" />
        <p class="help">{{ __('con_bills.security.guarantee_help') }}</p>
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('con_bills.security.save') }}</button>
    </form>
</x-layouts.panel>
