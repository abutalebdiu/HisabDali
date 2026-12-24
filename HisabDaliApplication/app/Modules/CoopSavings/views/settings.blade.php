{{-- M49.02 Fine, second person, SMS (/panel/coop_savings/settings). All off at the start. Needs $set, $sms. Added by hand (batch 30). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $taka = fn ($paisa) => $paisa === null ? null : preg_replace('/\.00$/', '', Money::toTaka((int) $paisa)); $kind = (string) old('fine_kind', $set['fine_kind'] ?? ''); @endphp
<x-layouts.panel :title="__('coop_savings.settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('coop_savings.settings.title') }}</h1>
    @include('coop_savings::partials.nav')
    <form method="POST" action="{{ route('panel.coop_savings.settings.update') }}" class="max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <fieldset class="card space-y-3"><legend class="font-semibold">{{ __('coop_savings.settings.fine') }}</legend><p class="help">{{ __('coop_savings.settings.fine_help') }}</p>
            @foreach (['', 'day', 'month'] as $k)<label class="flex items-center gap-2 text-sm"><input type="radio" name="fine_kind" value="{{ $k }}" class="h-5 w-5 border-gray-300 text-emerald-600" @checked($kind === $k)> {{ __('coop_savings.settings.kind.'.($k ?: 'none')) }}</label>@endforeach
            <div class="grid gap-3 sm:grid-cols-3"><x-form.number name="fine_paisa" :label="__('coop_savings.settings.sum')" :value="$taka($set['fine_paisa'])" /><x-form.number name="fine_after" :label="__('coop_savings.settings.after')" :value="$set['fine_after']" :decimals="0" /><x-form.number name="fine_most_paisa" :label="__('coop_savings.settings.most')" :value="$taka($set['fine_most_paisa'])" /></div>
            <x-form.checkbox name="fine_reason" :label="__('coop_savings.settings.reason')" :checked="$set['fine_reason']" /></fieldset>
        <fieldset class="card space-y-3"><legend class="font-semibold">{{ __('coop_savings.settings.second') }}</legend><x-form.number name="back_approve_paisa" :label="__('coop_savings.settings.above')" :value="$taka($set['back_approve_paisa'])" :help="__('coop_savings.settings.above_help')" /></fieldset>
        <fieldset class="card space-y-3"><legend class="font-semibold">{{ __('coop_savings.settings.sms') }}</legend><x-form.checkbox name="remind_sms" :label="__('coop_savings.settings.sms_on')" :checked="$set['remind_sms']" /><p class="help">{{ __('coop_savings.settings.sms_help', ['parts' => Display::number($sms['parts']), 'balance' => Display::number($sms['balance'])]) }}</p><p class="rounded-lg bg-gray-50 p-3 text-sm">{{ $sms['text'] }}</p></fieldset>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
