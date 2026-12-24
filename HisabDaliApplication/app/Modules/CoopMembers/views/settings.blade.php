{{-- M49.01 What kind of association it is, admission fee and shares. Needs $s, $today, $nameHint. Added by hand (batch 30). --}}
@php use App\Modules\CoopMembers\Support\CoopSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $w = fn (string $k, array $v = []) => __('coop_members.'.$k, $v); $f = fn (string $k) => __('coop_members.fields.'.$k); @endphp
<x-layouts.panel :title="$w('settings.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('settings.title') }}</h1>
    @include('coop_members::partials.nav', ['at' => 'settings'])
    <form method="POST" action="{{ route('panel.coop_members.settings.update') }}" class="max-w-3xl space-y-4" novalidate autocomplete="off">@csrf @method('PUT')
        <section class="card space-y-4"><h2 class="font-semibold">{{ $w('settings.society') }}</h2>
            @if ($s['kind'] === null)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('kind_ask') }}</p>@endif
            <fieldset class="space-y-2"><legend class="label">{{ $f('kind') }}</legend>
                @foreach (CoopSettings::KINDS as $kind)<label class="flex items-start gap-2"><input type="radio" name="kind" value="{{ $kind }}" class="mt-1 h-5 w-5" @checked(old('kind', $s['kind']) === $kind)> <span>{{ $w('kinds.'.$kind) }}</span></label>@endforeach
                @error('kind')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.text name="reg_number" :label="$f('reg_number')" :value="$s['reg_number']" maxlength="60" /><x-form.date name="reg_on" :label="$f('reg_on')" :value="$s['reg_on']" /></div>
            <x-form.text name="licence_words" :label="$f('licence_words')" :value="$s['licence_words']" maxlength="300" />
            @if ($s['kind'] !== null)<div class="rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-700"><p class="font-medium">{{ $w('law.title') }}</p><p class="mt-1">{{ $w('law.'.$s['kind']) }}</p>@if ($w('law.source.'.$s['kind']) !== '')<p class="help">{{ $w('law.source.'.$s['kind']) }}</p>@endif</div>@endif
            @if ($nameHint)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('law.name') }} {{ $w('law.source.registered') }}</p>@endif
        </section>
        <section class="card space-y-4"><h2 class="font-semibold">{{ $w('settings.money') }}</h2><p class="help !mt-0">{{ $w('settings.empty') }}</p>
            <x-form.number name="fee" :label="$f('fee')" :value="$s['fee_paisa'] === null ? null : Money::toTaka($s['fee_paisa'])" :help="$w('help.fee')" />
            <div><p class="label">{{ $w('settings.prices') }}</p>
                @if ($s['share_prices'] === [])<p class="text-sm text-gray-600">{{ $w('settings.no_price') }}</p>@else<ul class="text-sm">@foreach ($s['share_prices'] as $row)<li>{{ $w('settings.price_line', ['date' => Display::date(Carbon::parse($row['from'])), 'sum' => Money::show($row['paisa'])]) }}</li>@endforeach</ul>@endif</div>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="price" :label="$f('price')" :help="$w('help.price')" /><x-form.date name="price_from" :label="$f('price_from')" :value="$today" />
                <x-form.number name="shares_least" :decimals="0" :label="$f('shares_least')" :value="$s['shares_least']" :help="$w('help.least')" /><x-form.number name="shares_most" :decimals="0" :label="$f('shares_most')" :value="$s['shares_most']" :help="$w('help.least')" /></div>
            <x-form.checkbox name="share_parts" :label="$f('share_parts')" :checked="(bool) $s['share_parts']" :help="$w('help.share_parts')" />
        </section>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
