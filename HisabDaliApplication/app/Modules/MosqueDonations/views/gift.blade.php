{{-- M48.02 Money somebody gives. Needs $givers, $party, $words, $kind, $accounts, $funds, $own (kind => fund), $projects, $project, $today, $key. Added by hand (batch 30). --}}
@php
    use App\Modules\MosqueDonations\Models\MosqueDonation;
    $w = fn (string $k, array $v = []) => __('mosque_donations.'.$k, $v); $f = fn (string $k) => __('mosque_donations.fields.'.$k); $now = (string) old('kind', $kind);
    $list = implode(', ', array_map(fn ($fund, $k) => $w('gift.auto_row', ['kind' => $w('kinds.'.$k), 'fund' => $fund->name]), $own, array_keys($own)));
@endphp
<x-layouts.panel :title="$w('gift.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.mosque_donations.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('gift.title') }}</h1>
    @include('mosque_donations::partials.find', ['action' => route('panel.mosque_donations.create'), 'keep' => array_filter(['kind' => $kind, 'project' => $project])])
    <form method="POST" action="{{ route('panel.mosque_donations.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off">
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        @include('mosque_donations::partials.who', ['nameless' => true])
        <fieldset><legend class="label">{{ $f('kind') }} <span class="text-red-600">*</span></legend>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">@foreach (MosqueDonation::GIVEN as $one)<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="kind" value="{{ $one }}" class="h-5 w-5" @checked($now === $one)> {{ $w('kinds.'.$one) }}</label>@endforeach</div>
            <p class="help">{{ $w('gift.subscription_help') }}</p>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
        <div data-only-kind="other"><x-form.text name="kind_words" :label="$f('kind_words')" maxlength="60" /></div>
        <x-form.number name="amount" :label="$f('amount')" required class="text-xl" />
        @include('mosque_donations::partials.money', ['day' => $today, 'auto' => true, 'fundHelp' => $list === '' ? $w('gift.auto_general') : $w('gift.auto_help', ['list' => $list])])
        @if ($projects !== [])
            <div><label for="operation_id" class="label">{{ $f('operation_id') }}</label><select id="operation_id" name="operation_id" class="input"><option value="">{{ $w('gift.no_project') }}</option>@foreach ($projects as $id => $name)<option value="{{ $id }}" @selected((string) old('operation_id', $project) === (string) $id)>{{ $name }}</option>@endforeach</select><p class="help">{{ $w('gift.project_help') }}</p>@error('operation_id')<p class="error">{{ $message }}</p>@enderror</div>
        @endif
        @include('mosque_donations::partials.ask', ['name' => 'zakat_yes', 'label' => $w('gift.zakat_yes')])
        <x-form.text name="words" :label="$f('words')" maxlength="200" />
        <x-form.checkbox name="hide_name" :label="$f('hide_name')" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('actions.save') }}</button><a href="{{ route('panel.mosque_donations.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    <script>
        document.addEventListener('DOMContentLoaded', () => { const own = document.querySelector('[data-only-kind]'); if (! own) return;
            const show = () => { own.hidden = document.querySelector('input[name=kind]:checked')?.value !== own.dataset.onlyKind; };
            document.querySelectorAll('input[name=kind]').forEach(radio => radio.addEventListener('change', show)); show(); });
    </script>
</x-layouts.panel>
