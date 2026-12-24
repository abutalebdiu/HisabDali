{{-- M48.04 Building or repair, new or changed. Needs $project, $funds, $today, $key. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; $w = fn (string $k, array $v = []) => __('mosque_costs.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $new = ! $project->exists; $title = $new ? $w('projects.new') : $w('projects.edit', ['name' => $project->name]); $fund = (string) old('fund_id', $project->fund_id); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $new ? route('panel.mosque_costs.projects.index') : route('panel.mosque_costs.projects.show', $project) }}" class="btn-link !px-0">← {{ $new ? $w('nav.projects') : $project->name }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    <form method="POST" action="{{ $new ? route('panel.mosque_costs.projects.store') : route('panel.mosque_costs.projects.update', $project) }}" class="card max-w-2xl space-y-4" novalidate>
        @csrf @if ($new)<input type="hidden" name="form_key" value="{{ $key }}">@else @method('PUT') @endif
        <x-form.text name="name" :label="$f('name')" :value="$project->name" maxlength="120" required :help="$w('help.name')" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="budget" :label="$f('budget')" :value="$project->budget_paisa === null ? null : Money::toTaka($project->budget_paisa)" :help="$w('help.budget')" />
            @if ($funds !== [])<div><label for="fund_id" class="label">{{ $f('fund_id') }}</label><select id="fund_id" name="fund_id" class="input">@foreach ($funds as $id => $name)<option value="{{ $id }}" @selected($fund === (string) $id)>{{ $name }}</option>@endforeach</select>@error('fund_id')<p class="error">{{ $message }}</p>@enderror</div>@endif
            <x-form.date name="starts_on" :label="$f('starts_on')" :value="$project->starts_on?->toDateString() ?? $today" required />
            <x-form.date name="ends_on" :label="$f('ends_on')" :value="$project->ends_on?->toDateString()" />
        </div>
        <x-form.textarea name="notes" :label="$f('notes')" :value="$project->notes" maxlength="1000" rows="3" />
        @if ($new)<x-form.checkbox name="started" :label="$f('started')" />@endif
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ __('ui.save') }}</button><a href="{{ $new ? route('panel.mosque_costs.projects.index') : route('panel.mosque_costs.projects.show', $project) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
