{{-- M48.04 The short form of a cost. Needs what MosqueCostController::create() gives. Added by hand (batch 30). --}}
@php $w = fn (string $k, array $v = []) => __('mosque_costs.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $title = $project ? $project->name.': '.$w('kinds.'.$kind) : $w('kinds.'.$kind); @endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $project ? route('panel.mosque_costs.projects.show', $project) : route('panel.mosque_costs.index') }}" class="btn-link !px-0">← {{ $project?->name ?? $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $title }}</h1>
    @if ($kind === 'help')<p class="card mb-3 max-w-2xl !border-amber-200 bg-amber-50 text-sm text-amber-900">{{ $w('no_name') }}</p>@endif
    <form method="POST" action="{{ route('panel.mosque_costs.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="kind" value="{{ $kind }}">
        @foreach (['form', 'form_key', 'kind'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($kind === 'other')<x-form.select name="heading_id" :label="$f('heading_id')" :options="$headings" required />@else @error('heading_id')<p class="error" role="alert">{{ $message }}</p>@enderror @endif
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.number name="amount" :label="$f('amount')" class="text-lg" required />
            <x-form.date name="day" :label="$f('day')" :value="$today" :max="$today" required />
            <x-form.select name="account_id" :label="$f('account_id')" :options="$accounts" :value="$account" required />
            @include('funds::partials.pick', ['selected' => $fund])
            @if ($kind === 'help')<x-form.number name="people" :label="$f('people')" :decimals="0" />@endif
        </div>
        <x-form.text name="words" :label="$kind === 'help' ? $f('words_help') : $f('words')" maxlength="300" :help="$w($kind === 'help' ? 'help.words_help' : 'help.words')" :required="$kind === 'help'" />
        @if ($projects !== [])<x-form.select name="project_id" :label="$f('project_id')" :options="$projects" :value="$project?->getKey()" />@endif
        @if ($suppliers !== [])<x-form.select name="party_id" :label="$f('party_id')" :options="$suppliers" />@endif
        <button type="submit" class="btn-primary w-full sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
