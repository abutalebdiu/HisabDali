{{-- M53.04 Write or put right money that came from abroad. Needs $remit (null = new), $old, $purposes, $places, $senders, $today, $key, $hint. Added by hand (batch 33). --}}
@php
    use App\Modules\FamilyRemits\Models\FamilyRemit; use App\Support\Display; use Carbon\CarbonImmutable;
    $w = fn (string $k, array $v = []) => __('family_remits.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); $title = $w($remit === null ? 'write' : 'edit');
    $v = fn (string $k) => old($k, $old[$k] ?? null); $tile = 'flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 p-3 text-sm';
    $more = $remit !== null && ($remit->said('country') || $remit->said('foreign_sum') || $remit->said('fee')) || $errors->hasAny(['country', 'currency', 'foreign_sum', 'fee']);
@endphp
<x-layouts.panel :title="$title">
    <p class="mb-2 text-sm"><a href="{{ $remit ? route('panel.family_remits.show', $remit) : route('panel.family_remits.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold">{{ $title }}</h1>
    <form method="POST" action="{{ $remit ? route('panel.family_remits.update', $remit) : route('panel.family_remits.store') }}" class="max-w-2xl space-y-4" novalidate>@csrf @if ($remit) @method('PUT') @endif
        <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <section class="card space-y-4">
            <div><label for="sender" class="label">{{ $f('sender') }}</label>
                <select id="sender" name="sender" @class(['input', 'input-error' => $errors->has('sender')])><option value="">{{ __('ui.select_one') }}</option>
                    @foreach ($senders as $group => $names)<optgroup label="{{ $w('groups.'.$group) }}">@foreach ($names as $id => $name)<option value="{{ $id }}" @selected((string) $v('sender') === (string) $id)>{{ $name }}</option>@endforeach</optgroup>@endforeach</select>@error('sender')<p class="error">{{ $message }}</p>@enderror</div>
            <x-form.text name="new_name" :label="$f('new_name')" :help="$w('new_name_help')" maxlength="80" />
            @if (! $old['plain'])<p class="help">{{ $w('not_plain') }}</p>@foreach (['sum', 'incentive', 'day', 'account', 'words'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $old[$k] }}">@endforeach
            @else
                <div><label for="sum" class="label">{{ $f('sum') }} <span class="text-red-600" title="{{ __('ui.required_mark') }}">*</span></label>
                    <input type="text" inputmode="decimal" autocomplete="off" id="sum" name="sum" value="{{ Display::number($v('sum') ?? '') }}" @class(['input !py-3 !text-2xl font-semibold', 'input-error' => $errors->has('sum')])><p class="help">{{ $w('sum_help') }}</p>@error('sum')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label for="incentive" class="label">{{ $f('incentive') }}</label>
                    <input type="text" inputmode="decimal" autocomplete="off" id="incentive" name="incentive" value="{{ Display::number($v('incentive') ?? '') }}" @class(['input', 'input-error' => $errors->has('incentive')])><p class="help">{{ $w('incentive_help') }}@if (($hint['percent'] ?? '') !== '') {{ $w('incentive_hint', ['percent' => Display::number($hint['percent']), 'date' => Display::date(CarbonImmutable::parse($hint['day']))]) }}@endif</p>@error('incentive')<p class="error">{{ $message }}</p>@enderror</div>
                <x-form.date name="day" :label="$f('day')" :value="$old['day']" :max="$today" required />
                <fieldset><legend class="label">{{ $f('account') }}</legend><div class="flex flex-wrap gap-2">@foreach ($places as $id => $name)<label class="{{ $tile }}"><input type="radio" name="account" value="{{ $id }}" @checked((string) $v('account') === (string) $id)> {{ $name }}</label>@endforeach</div>@error('account')<p class="error">{{ $message }}</p>@enderror</fieldset>
            @endif
        </section>
        <section class="card space-y-4">
            <fieldset><legend class="label">{{ $f('way') }}</legend><div class="flex flex-wrap gap-2">@foreach (FamilyRemit::WAYS as $way)<label class="{{ $tile }}"><input type="radio" name="way" value="{{ $way }}" @checked($v('way') === $way)> {{ $w('ways.'.$way) }}</label>@endforeach</div>@error('way')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <x-form.text name="by_whom" :label="$f('by_whom')" :value="$old['by_whom'] ?? null" maxlength="80" />
            @if ($old['plain'])<x-form.text name="words" :label="$f('words')" :value="$old['words'] ?? null" maxlength="200" />@endif
        </section>
        <details class="card" @if ($errors->has('purposes*') || $purposes[0]['name'] !== '') open @endif><summary class="cursor-pointer font-medium">{{ $w('purposes') }}</summary><p class="help">{{ $w('purposes_help') }}</p>
            <ol class="mt-3 space-y-2">@foreach ($purposes as $i => $p)<li class="grid grid-cols-2 gap-2"><input type="text" name="purposes[{{ $i }}][name]" value="{{ $p['name'] ?? '' }}" maxlength="60" class="input" list="purposes" placeholder="{{ $f('purpose') }}" aria-label="{{ $f('purpose') }} {{ Display::number($i + 1) }}">
                <input type="text" inputmode="decimal" autocomplete="off" name="purposes[{{ $i }}][sum]" value="{{ Display::number($p['sum'] ?? '') }}" class="input" placeholder="{{ $f('purpose_sum') }}" aria-label="{{ $f('purpose_sum') }} {{ Display::number($i + 1) }}">
                @foreach (['name', 'sum'] as $k)@error('purposes.'.$i.'.'.$k)<p class="error col-span-2">{{ $message }}</p>@enderror @endforeach</li>@endforeach</ol>
            <datalist id="purposes">@foreach ((array) $w('purpose_ideas') as $idea)<option value="{{ $idea }}">@endforeach</datalist>@error('purposes')<p class="error">{{ $message }}</p>@enderror</details>
        <details class="card" @if ($more) open @endif><summary class="cursor-pointer font-medium">{{ $w('foreign') }}</summary><p class="help">{{ $w('foreign_help') }}</p>
            <div class="mt-3 grid grid-cols-2 gap-3"><x-form.text name="country" :label="$f('country')" :value="$old['country'] ?? null" maxlength="60" />
                <div><label for="currency" class="label">{{ $f('currency') }}</label><select id="currency" name="currency" class="input"><option value="">{{ __('ui.select_one') }}</option>@foreach ((array) config('hisabdali.family.remit_currencies') as $c)<option value="{{ $c }}" @selected($v('currency') === $c)>{{ $w('currencies.'.$c) }}</option>@endforeach</select>@error('currency')<p class="error">{{ $message }}</p>@enderror</div>
                @foreach (['foreign_sum', 'fee'] as $k)<div><label for="{{ $k }}" class="label">{{ $f($k) }}</label><input type="text" inputmode="decimal" autocomplete="off" id="{{ $k }}" name="{{ $k }}" value="{{ Display::number($v($k) ?? '') }}" class="input">@error($k)<p class="error">{{ $message }}</p>@enderror</div>@endforeach</div></details>
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary px-5 py-3 text-base">{{ __('ui.save') }}</button><a href="{{ route('panel.family_remits.index') }}" class="btn-secondary px-5 py-3 text-base">{{ __('ui.cancel') }}</a></div>
    </form>
    @if ($remit)<form method="POST" action="{{ route('panel.family_remits.undo', $remit) }}" class="card mt-4 max-w-2xl">@csrf<h2 class="font-semibold">{{ $w('undo') }}</h2><p class="help">{{ $w('undo_help') }}</p>
        <fieldset class="mt-2"><legend class="label">{{ __('family.form.why') }}</legend><div class="flex flex-wrap gap-3">@foreach ((array) $w('whys') as $k => $said)<label class="flex items-center gap-2"><input type="radio" name="why" value="{{ $k }}" @checked($loop->first)> {{ $said }}</label>@endforeach</div></fieldset><button type="submit" class="btn-secondary mt-3">{{ $w('undo') }}</button></form>@endif
</x-layouts.panel>
