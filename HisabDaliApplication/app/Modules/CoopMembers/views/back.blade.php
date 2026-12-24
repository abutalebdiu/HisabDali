{{-- M49.01 The money of shares given back, not at a registered cooperative. Needs what ShareController::back gives. Added by hand (batch 30). --}}
@php use App\Modules\CoopMembers\Support\CoopSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; $w = fn (string $k, array $v = []) => __('coop_members.'.$k, $v); $f = fn (string $k) => __('coop_members.fields.'.$k); @endphp
<x-layouts.panel :title="$w('back.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_members.show', $party) }}" class="btn-link !px-0">← {{ $party->name }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $w('back.title') }}: {{ $party->name }}</h1>
    @if ($kind === CoopSettings::REGISTERED || $kind === null)
        <div class="card max-w-2xl space-y-3 text-sm"><p>{{ $kind === null ? $w('errors.kind_first') : $w('back.registered') }}</p>
            <p class="flex flex-wrap gap-2">@if ($kind === null)<a href="{{ route('panel.coop_members.settings') }}" class="btn-primary">{{ $w('kind_button') }}</a>@endif<a href="{{ route('panel.coop_members.hand', $party) }}" class="btn-secondary">{{ $w('back.way') }}</a></p></div>
    @elseif ($shares['count'] === 0)<p class="card max-w-2xl text-gray-600">{{ $w('no_shares') }}</p>
    @else
        <form method="POST" action="{{ route('panel.coop_members.back.store', $party) }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">
            @csrf <input type="hidden" name="form_key" value="{{ old('form_key', $key) }}">
            <p class="text-sm text-gray-700">{{ $w('back.sum', ['n' => Display::number($shares['count']), 'sum' => Money::show($shares['paisa'])]) }}</p>
            <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="count" :decimals="0" :label="$f('count')" :value="$shares['count']" required /><x-form.date name="day" :label="$f('day')" :value="$today" required /></div>
            <x-form.select name="account_id" :label="$f('account_from')" :options="$accounts" :value="$account" required />
            <x-form.text name="note" :label="$f('note')" maxlength="200" />
            @if (session('ask') === 'yes')<label class="flex items-center gap-2 rounded-lg bg-amber-50 px-3 py-3 text-amber-900"><input type="checkbox" name="yes" value="1" class="h-5 w-5"> {{ $w('back.yes') }}</label>@endif
            @error('yes')<p class="error" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="btn-primary">{{ $w('back.save') }}</button>
        </form>
    @endif
</x-layouts.panel>
