{{-- M51.01, M51.02 Money somebody of the country gives. Needs $givers, $party, $words, $kind, $grants (id => name), $grant, $accounts, $projects, $project, $funds, $amount (paisa or null), $today, $key. Added by hand (batch 31). --}}
@php
    use App\Modules\ClubGifts\Models\ClubGift; use App\Modules\Ledger\Support\Money;
    $w = fn (string $k, array $v = []) => __('club_gifts.'.$k, $v); $f = fn (string $k) => __('club_gifts.fields.'.$k); $now = (string) old('kind', $kind); $terms = (string) old('grant_id', $grant); $terms = isset($grants[$terms]) ? $terms : '';
@endphp
<x-layouts.panel :title="$w('gift.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_gifts.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('gift.title') }}</h1>
    @include('mosque_donations::partials.find', ['action' => route('panel.club_gifts.create'), 'keep' => array_filter(['kind' => $kind, 'project' => $project])])
    <form method="POST" action="{{ route('panel.club_gifts.store') }}" class="card max-w-2xl space-y-5" novalidate autocomplete="off" data-gift>
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        @error('form')<p class="error" role="alert">{{ $message }}</p>@enderror
        <fieldset><legend class="label">{{ $f('kind') }} <span class="text-red-600">*</span></legend>
            <div class="grid grid-cols-2 gap-2">@foreach (ClubGift::GIVEN as $one)<label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50"><input type="radio" name="kind" value="{{ $one }}" class="h-5 w-5" @checked($now === $one)> {{ $w('kinds.'.$one) }}</label>@endforeach</div>
            <p class="help">{{ $w('gift.kind_help') }}</p>@error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
        @if ($grants !== [])
            <div data-grant><label for="grant_id" class="label">{{ $f('grant_id') }}</label><select id="grant_id" name="grant_id" class="input"><option value="">{{ $w('gift.no_grant') }}</option>@foreach ($grants as $id => $name)<option value="{{ $id }}" @selected($terms === (string) $id)>{{ $name }}</option>@endforeach</select><p class="help">{{ $w('gift.grant_help') }}</p>@error('grant_id')<p class="error">{{ $message }}</p>@enderror</div>
        @endif
        <div data-giver class="space-y-5">@include('mosque_donations::partials.who', ['nameless' => true]) @include('club_gifts::partials.project')</div>
        <x-form.number name="amount" :label="$f('amount')" :value="$amount === null ? null : Money::toTaka($amount)" required class="text-xl" />
        @include('mosque_donations::partials.money', ['day' => $today, 'auto' => true, 'autoWords' => $w('gift.fund_auto'), 'fundHelp' => $w('gift.fund_help')])
        <x-form.text name="words" :label="$f('words')" maxlength="200" />
        <x-form.checkbox name="hide_name" :label="$f('hide_name')" />
        <div class="flex flex-wrap gap-2"><button type="submit" class="btn-primary !px-8 !py-3 text-base">{{ $w('actions.save') }}</button><a href="{{ route('panel.club_gifts.index') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        <p class="text-sm"><a href="{{ route('panel.club_gifts.foreign.index') }}" class="underline">{{ $w('gift.foreign') }}</a></p>
    </form>
    <script>
        document.addEventListener('DOMContentLoaded', () => { const form = document.querySelector('[data-gift]'), grant = form.querySelector('[data-grant]'), giver = form.querySelector('[data-giver]');
            const show = () => { const on = form.querySelector('input[name=kind]:checked')?.value === 'grant'; grant?.classList.toggle('hidden', ! on); giver.classList.toggle('hidden', on && !! grant?.querySelector('select').value); };
            form.addEventListener('change', show); show(); });
    </script>
</x-layouts.panel>
