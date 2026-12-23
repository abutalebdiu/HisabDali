{{-- M47.05 Something of a client that has to be renewed, new or changed. Needs what RenewalController::create or ::edit gives. Added by hand (batch 29). --}}
@php use App\Modules\FreeProjects\Support\Fx; $r = $renewal; $title = __('free_renewals.form.'.($r ? 'edit' : 'create')); $currencies = Fx::options(); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $r ? route('panel.free_renewals.show', $r) : route('panel.free_renewals.index') }}" class="btn-link !px-0">← {{ $r ? $r->name : __('free_renewals.title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <p class="mb-3 max-w-3xl rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('free_renewals.form.no_secret') }}</p>
    @error('form')<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $message }}</p>@enderror
    @if ($clients === [])<p class="card mb-3 max-w-3xl text-sm">{{ __('free_renewals.form.no_client') }} @allowed('service.freelance.project.view')<a href="{{ route('panel.free_clients.index') }}" class="btn-link">{{ __('free_renewals.form.to_clients') }}</a>@endallowed</p>@endif
    <form method="POST" action="{{ $r ? route('panel.free_renewals.update', $r) : route('panel.free_renewals.store') }}" enctype="multipart/form-data" class="card max-w-3xl space-y-4" novalidate>@csrf @if ($r)@method('PUT')@else<input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">@endif
        <div class="grid gap-3 sm:grid-cols-2">
            <x-form.select name="party_id" :label="__('free_renewals.fields.party_id')" :options="['' => __('free_renewals.form.pick')] + $clients" :value="$party" required />
            <x-form.select name="kind" :label="__('free_renewals.fields.kind')" :options="$kinds" :value="$r?->kind" required />
            <x-form.text name="name" :label="__('free_renewals.fields.name')" :value="$r?->name" placeholder="example.com" maxlength="120" required />
            <x-form.text name="provider" :label="__('free_renewals.fields.provider')" :value="$r?->provider" :help="__('free_renewals.form.provider_help')" maxlength="80" />
            <x-form.date name="ends_on" :label="__('free_renewals.fields.ends_on')" :value="$r?->ends_on?->toDateString()" required />
            <x-form.number name="months" :decimals="0" :label="__('free_renewals.fields.months')" :value="$r?->months ?? 12" :help="__('free_renewals.form.months_help')" required />
            <x-form.select name="payer" :label="__('free_renewals.fields.payer')" :options="__('free_renewals.payers')" :value="$r?->payer ?? 'us'" required />
            <x-form.select name="project_id" :label="__('free_renewals.fields.project_id')" :options="['' => __('free_renewals.form.no_project')] + $projects" :value="$project" />
        </div>
        <label class="flex items-center gap-2"><input type="checkbox" name="auto_renew" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($errors->any() ? old('auto_renew') : $r?->auto_renew)>{{ __('free_renewals.fields.auto_renew') }}</label>
        <fieldset class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3"><legend class="sr-only">{{ __('free_renewals.form.sums') }}</legend>
            <x-form.number name="cost" :label="__('free_renewals.fields.cost_usual')" :value="$r?->cost_minor === null ? null : Fx::plain($r->cost_minor)" /><x-form.select name="cost_currency" :label="__('free_renewals.fields.cost_currency')" :options="$currencies" :value="$r?->cost_currency ?? 'USD'" />
            <x-form.number name="price" :label="__('free_renewals.fields.price')" :value="$r?->price_minor === null ? null : Fx::plain($r->price_minor)" /><x-form.select name="price_currency" :label="__('free_renewals.fields.price_currency')" :options="$currencies" :value="$r?->price_currency ?? 'BDT'" />
            <p class="help col-span-2">{{ __('free_renewals.form.sums_help') }}</p>
        </fieldset>
        <x-form.text name="notes" :label="__('free_renewals.fields.notes')" :value="$r?->notes" maxlength="300" />
        @if ($mayPaper)<div><label class="label" for="paper">{{ __('free_renewals.fields.paper') }}</label><input type="file" id="paper" name="paper" class="input" accept="image/*,application/pdf"><p class="help">{{ __('free_renewals.form.paper_help') }}</p>@error('paper')<p class="error" role="alert">{{ $message }}</p>@enderror</div>@endif
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('free_renewals.buttons.keep') }}</button>
    </form>
</x-layouts.panel>
