{{-- M47.01 Add or change a client. Needs $party, $client, $currencies. Added by hand (batch 29). --}}
@php $new = ! $party->exists; $f = fn (string $k) => __('free_projects.clients.fields.'.$k); $h = fn (string $k) => __('free_projects.clients.help.'.$k); $title = $new ? __('free_projects.clients.new') : __('free_projects.edit_title', ['name' => $party->name]); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.free_clients.index') : route('panel.free_clients.show', $party) }}" class="btn-link !px-0">← {{ $new ? __('free_projects.clients.title') : $party->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? route('panel.free_clients.store') : route('panel.free_clients.update', $party) }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>@csrf @unless ($new) @method('PUT') @endunless
        <div class="sm:col-span-2"><x-form.text name="client_name" :label="$f('client_name')" :value="$party->name" maxlength="100" required />@if ($errors->has('same_person') || old('same_person'))<div class="mt-2">@error('same_person')<p class="error">{{ $message }}</p>@enderror<x-form.checkbox name="same_person" :label="__('free_projects.form.same_yes')" /></div>@endif</div>
        <x-form.text name="country" :label="$f('country')" :value="$client->country" maxlength="60" /><x-form.select name="currency" :label="$f('currency')" :options="$currencies" :value="$client->currency" required />
        <x-form.text name="email" type="email" :label="$f('email')" :value="$client->email" maxlength="150" /><x-form.text name="phone" type="tel" :label="$f('phone')" :value="$client->phone" maxlength="40" :help="$h('phone')" />
        <x-form.mobile name="client_mobile" :label="$f('client_mobile')" :value="$party->mobile" :help="$h('client_mobile')" /><x-form.select name="paper_lang" :label="$f('paper_lang')" :options="__('free_projects.clients.langs')" :value="$client->paper_lang" :help="__('free_projects.clients.lang_auto')" />
        <div class="sm:col-span-2"><x-form.textarea name="bill_address" :label="$f('bill_address')" :value="$client->bill_address" rows="2" maxlength="300" /></div>
        <x-form.text name="tax_no" :label="$f('tax_no')" :value="$client->tax_no" maxlength="60" :help="$h('tax_no')" />
        <div class="sm:col-span-2"><x-form.textarea name="notes" :label="$f('notes')" :value="$client->notes" rows="3" maxlength="1000" :help="__('free_projects.help.notes')" /></div>
        <div class="sm:col-span-2"><button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('ui.save') }}</button></div>
    </form>
</x-layouts.panel>
