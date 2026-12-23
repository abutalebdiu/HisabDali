{{-- M45.01 Add or change a project: the few things that are needed on top, the rest folded in. Needs $project, $clients, $managers, $formKey. Added by hand (batch 28). --}}
@php
    use App\Modules\ConProjects\Models\ConProject; use App\Modules\Ledger\Support\Money;
    $new = ! $project->exists; $title = $new ? __('con_projects.new') : __('con_projects.edit_title', ['name' => $project->name]);
    $f = fn (string $k) => __('con_projects.fields.'.$k); $h = fn (string $k) => __('con_projects.help.'.$k); $taka = fn (?int $p) => $p === null ? null : Money::toTaka($p);
    $budgetErrors = array_map(fn ($k) => 'budget_'.$k, ConProject::BUDGET);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.con_projects.index') : route('panel.con_projects.show', $project) }}" class="btn-link !px-0">← {{ $new ? __('con_projects.title') : $project->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? route('panel.con_projects.store') : route('panel.con_projects.update', $project) }}" class="max-w-3xl space-y-4" novalidate>
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $formKey }}">@else @method('PUT') @endif
        <section class="card grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2"><x-form.text name="name" :label="$f('name')" :value="$project->name" required maxlength="120" :help="$h('name')" /></div>
            <div class="sm:col-span-2 space-y-3">
                @if ($clients !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="['' => __('con_projects.form.pick')] + $clients" :value="$project->party_id" />@endif
                <details @if ($clients === [] || filled(old('client_name')) || $errors->hasAny(['client_name', 'client_mobile', 'same_person'])) open @endif><summary class="cursor-pointer text-sm font-medium text-emerald-800">+ {{ __('con_projects.form.new_client') }}</summary>
                    <div class="mt-2 grid gap-3 sm:grid-cols-2"><x-form.text name="client_name" :label="$f('client_name')" maxlength="100" /><x-form.mobile name="client_mobile" :label="$f('client_mobile')" /></div>
                    <p class="help">{{ $h('client_name') }}</p>
                    @if ($errors->has('same_person') || old('same_person'))<div class="mt-2">@error('same_person')<p class="error">{{ $message }}</p>@enderror<x-form.checkbox name="same_person" :label="__('con_projects.form.same_yes')" /></div>@endif
                </details>
            </div>
            <x-form.number name="contract" :label="$f('contract')" :value="$taka($project->base_paisa)" :help="$h('contract')" />
            <div class="pt-1 sm:pt-7"><x-form.checkbox name="is_government" :label="$f('is_government')" :checked="$project->is_government" /></div>
            <x-form.date name="starts_on" :label="$f('starts_on')" :value="$project->starts_on?->toDateString()" required /><x-form.date name="ends_on" :label="$f('ends_on')" :value="$project->ends_on?->toDateString()" />
            @if ($new)<div class="sm:col-span-2"><x-form.checkbox name="started" :label="$f('started')" :checked="true" :help="$h('started')" /></div>@endif
        </section>

        <details class="card" @if ($errors->hasAny(['site_address', 'district', 'upazila'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_projects.form.place') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2"><div class="sm:col-span-2"><x-form.text name="site_address" :label="$f('site_address')" :value="$project->site_address" maxlength="250" /></div>
                <div><label for="district" class="label">{{ $f('district') }}</label>@include('site.partials.location-select', ['id' => 'district', 'name' => 'district', 'selected' => old('district', $project->district), 'placeholder' => __('account.register.district_pick'), 'class' => 'input'])@error('district')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label for="upazila" class="label">{{ $f('upazila') }}</label>@include('site.partials.upazila-select', ['id' => 'upazila', 'name' => 'upazila', 'districtId' => 'district', 'selected' => old('upazila', $project->upazila), 'class' => 'input'])@error('upazila')<p class="error">{{ $message }}</p>@enderror</div></div>
        </details>

        <details class="card" @if ($errors->hasAny(['tender_no', 'work_order_no', 'retention', 'defects_months', 'manager_membership_id', 'notes'])) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_projects.form.papers') }}</summary>
            <div class="mt-3 grid gap-4 sm:grid-cols-2"><x-form.text name="tender_no" :label="$f('tender_no')" :value="$project->tender_no" maxlength="80" /><x-form.text name="work_order_no" :label="$f('work_order_no')" :value="$project->work_order_no" maxlength="80" />
                <x-form.number name="retention" :label="$f('retention')" :value="$project->retention_bp === null ? null : $project->retention_bp / 100" :help="$h('retention')" /><x-form.number name="defects_months" :decimals="0" :label="$f('defects_months')" :value="$project->defects_months" :help="$h('defects_months')" />
                <div class="sm:col-span-2"><x-form.select name="manager_membership_id" :label="$f('manager_membership_id')" :options="['' => __('con_projects.form.nobody')] + $managers" :value="$project->manager_membership_id" :help="$h('manager')" /></div>
                <div class="sm:col-span-2"><x-form.textarea name="notes" :label="$f('notes')" :value="$project->notes" rows="3" maxlength="1000" /></div></div>
        </details>

        <details class="card" @if ($errors->hasAny($budgetErrors)) open @endif><summary class="cursor-pointer font-semibold">{{ __('con_projects.form.budget') }}</summary><p class="help">{{ $h('budget') }}</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">@foreach (ConProject::BUDGET as $kind)<x-form.number :name="'budget_'.$kind" :label="$f('budget_'.$kind)" :value="$taka($project->{'budget_'.$kind.'_paisa'})" />@endforeach</div>
        </details>
        <button type="submit" class="btn-primary w-full !py-3 sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
