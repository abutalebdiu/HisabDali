{{-- M51.01 The usual subscription and admission fee. Needs $set. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\RegularDues\Support\DuePlans; $w = fn (string $k) => __('club_people.dues.'.$k); $f = fn (string $k) => __('club_people.fields.'.$k); $taka = fn (?int $p) => $p === null ? null : Money::toTaka($p); @endphp
<x-layouts.panel :title="$w('settings')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.club_dues.index') }}" class="btn-link !px-0">← {{ $w('title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('settings') }}</h1>
    <p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('settings_help') }}</p>
    <form method="POST" action="{{ route('panel.club_dues.settings.update') }}" class="card max-w-2xl space-y-4" novalidate autocomplete="off">@csrf @method('PUT')
        <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="due" :label="$f('due')" :value="$taka($set['due_paisa'])" />
            <x-form.select name="due_freq" :label="$f('freq')" :value="$set['due_freq']" :options="collect(DuePlans::FREQS)->mapWithKeys(fn ($k) => [$k => __('regular_dues.freqs.'.$k)])->all()" required />
            <x-form.number name="fee" :label="$f('fee')" :value="$taka($set['fee_paisa'])" /></div>
        <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
</x-layouts.panel>
