{{-- M58.03 One step for one cow; only its own fields, works without javascript. Needs $cow, $step, $last, $knows, $today, $formKey, $payments, $payment, $parties, $due, $semen. Added by hand (batch 35). --}}
@php use App\Modules\DairyBreeding\Support\BreedingSettings as S; use App\Support\Display; use Carbon\CarbonImmutable; $d = fn ($x) => Display::date(CarbonImmutable::parse($x)); @endphp
<x-layouts.panel :title="__('dairy_breeding.buttons.'.$step).': '.$cow->asset->name">
    <a href="{{ route('panel.dairy_breeding.show', $cow) }}" class="btn-link !px-0">← {{ $cow->asset->name }}</a>
    <h1 class="mb-4 mt-1 text-xl font-semibold sm:text-2xl">{{ __('dairy_breeding.buttons.'.$step) }}: {{ $cow->asset->name }}</h1>
    <form method="POST" action="{{ route('panel.dairy_breeding.store', [$cow, $step]) }}" class="max-w-2xl space-y-4" novalidate>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        @foreach (['form', 'form_key', 'kind', 'unit'] as $bag)@error($bag)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        <section class="card space-y-4">
            @if ($step === 'check')
                <fieldset><legend class="label">{{ __('dairy_breeding.fields.yes') }}</legend><div class="flex flex-wrap gap-2">@foreach (['1', '0'] as $v)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-4 py-3"><input type="radio" name="yes" value="{{ $v }}" class="h-5 w-5" @checked((string) old('yes') === $v)> {{ __('dairy_breeding.yes.'.$v) }}</label>@endforeach</div>@error('yes')<p class="error">{{ $message }}</p>@enderror</fieldset>
            @endif
            @if ($step !== 'days')<x-form.date name="on" :label="__('dairy_breeding.on.'.$step)" :value="$today" :max="$today" required :help="$step === 'check' && $last?->served_on ? __('dairy_breeding.help.served', ['day' => $d($last->served_on)]) : null" />@endif
            @if ($step === 'serve')
                <fieldset><legend class="label">{{ __('dairy_breeding.fields.way') }}</legend><div class="flex flex-wrap gap-2">@foreach (['ai', 'bull'] as $way)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-4 py-3"><input type="radio" name="way" value="{{ $way }}" class="h-5 w-5" @checked(old('way', 'ai') === $way)> {{ __('dairy_breeding.ways.'.$way) }}</label>@endforeach</div>@error('way')<p class="error">{{ $message }}</p>@enderror</fieldset>
                <x-form.text name="semen" :label="__('dairy_breeding.fields.semen')" maxlength="100" list="semen-names" :help="__('dairy_breeding.help.semen')" />
                @if ($semen !== [])<datalist id="semen-names">@foreach ($semen as $s)<option value="{{ $s }}"></option>@endforeach</datalist>@endif
                <x-form.text name="by_whom" :label="__('dairy_breeding.fields.by_whom')" maxlength="100" />
            @endif
            @if ($step === 'known')<x-form.date name="served_on" :label="__('dairy_breeding.fields.served_on')" :max="$today" :help="__('dairy_breeding.help.known')" />@endif
            @if (in_array($step, ['check', 'known'], true))<x-form.date name="expected_on" :label="__('dairy_breeding.fields.expected_on')" :min="$today" :help="$due ? __('dairy_breeding.help.expected', ['day' => $d($due), 'n' => Display::number((int) S::get('due_spread'))]) : __('dairy_breeding.help.'.($knows ? 'expected_cow' : 'expected_type'))" />@endif
            @if ($step === 'days')
                <x-form.date name="expected_on" :label="__('dairy_breeding.fields.expected_on')" :value="$last->expected_on?->toDateString()" :help="$knows ? __('dairy_breeding.help.spread', ['n' => Display::number((int) S::get('due_spread'))]) : null" />
                <x-form.date name="dry_on" :label="__('dairy_breeding.fields.dry_on')" :value="$last->dry_on?->toDateString()" :help="$knows ? __('dairy_breeding.facts.dry', ['dry' => Display::number((int) S::get('dry_days'))]) : null" />
            @endif
            @if ($step === 'dry')<p class="help">{{ __('dairy_breeding.facts.dry', ['dry' => Display::number((int) S::get('dry_days'))]) }}</p>@endif
            @if ($step === 'heat' && $last?->waits())<p class="help">{{ __('dairy_breeding.help.heat_again') }}</p>@endif
            @if ($step === 'lost')<p class="help">{{ __('dairy_breeding.help.lost') }}</p>@endif
        </section>
        @if ($step === 'calve')
            @error('calves')<p class="error" role="alert">{{ $message }}</p>@enderror
            @for ($i = 0; $i < (int) S::get('calves_max'); $i++)
                @if ($i === 1)<details class="card" @if (old('calves.1.how')) open @endif><summary class="cursor-pointer font-medium">{{ __('dairy_breeding.twin') }}</summary><div class="mt-3 space-y-3">@else<section class="card space-y-3">@endif
                <fieldset><legend class="label">{{ __('dairy_breeding.fields.how') }}</legend><div class="flex flex-wrap gap-2">@foreach (['female', 'male', 'dead'] as $how)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-4 py-3"><input type="radio" name="calves[{{ $i }}][how]" value="{{ $how }}" class="h-5 w-5" @checked(old('calves.'.$i.'.how') === $how)> {{ __('dairy_breeding.how.'.$how) }}</label>@endforeach</div>@error('calves.'.$i.'.how')<p class="error">{{ $message }}</p>@enderror</fieldset>
                <div class="grid gap-3 sm:grid-cols-2"><x-form.text :name="'calves['.$i.'][name]'" :label="__('dairy_breeding.fields.name')" maxlength="100" :help="$i === 0 ? __('dairy_breeding.help.name') : null" /><x-form.text :name="'calves['.$i.'][tag]'" :label="__('dairy_breeding.fields.tag')" maxlength="40" /></div>
                @if ($i === 1)</div></details>@else</section>@endif
            @endfor
            <p class="help">{{ __('dairy_breeding.help.calve') }}</p>
        @endif
        @if ($payments !== [])
            <details class="card" @if (old('cost') || $errors->has('cost') || $errors->has('party_id')) open @endif><summary class="cursor-pointer font-medium">{{ __('dairy_breeding.cost') }}</summary>
                <div class="mt-3 grid gap-3 sm:grid-cols-2"><x-form.number name="cost" :label="__('dairy_breeding.fields.cost')" /><x-form.select name="pay" :label="__('dairy_breeding.fields.pay')" :options="(array) __('livestock.pays')" value="now" /><x-form.select name="payment_account_id" :label="__('dairy_breeding.fields.payment_account_id')" :options="$payments" :value="$payment" /><x-form.select name="party_id" :label="__('dairy_breeding.fields.party_id')" :options="$parties" /></div></details>
        @endif
        @if ($step !== 'days')<section class="card"><x-form.text name="note" :label="__('dairy_breeding.fields.note')" maxlength="300" /></section>@endif
        <button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
