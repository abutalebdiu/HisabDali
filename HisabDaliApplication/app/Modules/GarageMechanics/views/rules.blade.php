{{-- M84.04 Rules of commission (/panel/garage_commission): the owner chooses the way and types the figure; none is proposed. Needs what GarageCommissionController::index gives. Added by hand (batch 47). --}}
@php use App\Support\Display; use Illuminate\Support\Carbon; $basis = is_string(old('basis')) ? old('basis') : null; @endphp
<x-layouts.panel :title="__('garage_commission.title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ __('garage_commission.title') }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ __('garage_commission.intro') }}</p>
    @include('garage_mechanics::partials.nav', ['at' => 'rules'])
    @if ($waiting > 0)<p class="card mb-4 max-w-3xl border-amber-300 bg-amber-50 text-sm">{{ __('garage_commission.waiting_since', ['n' => Display::number($waiting), 'day' => Display::date(Carbon::parse($since))]) }}</p>@endif
    <section class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('garage_commission.today') }}</h2>
        <p>{{ __('garage_commission.everybody') }}: <span class="font-medium">{{ $now['all']?->text() ?? __('garage_commission.not_set') }}</span></p>
        @foreach ($now['own'] as $r)<p>{{ $r->mechanic?->name }}: <span class="font-medium">{{ $r->text() }}</span></p>@endforeach</section>
    @if ($manage)
        <form method="POST" action="{{ route('panel.garage_commission.store') }}" class="card mb-4 max-w-3xl space-y-4" novalidate>@csrf
            <h2 class="font-semibold">{{ __('garage_commission.new') }}</h2>
            <fieldset><legend class="label">{{ __('garage_commission.fields.basis') }}</legend><div class="grid gap-3">
                <div class="rounded-lg border border-gray-300 px-3 py-2"><label class="flex min-h-11 items-center gap-2"><input type="radio" name="basis" value="percent" class="h-5 w-5 text-emerald-600" @checked($basis === 'percent')> {{ __('garage_commission.basis.percent') }}</label><x-form.number name="percent" :label="__('garage_commission.fields.percent')" class="text-lg" /></div>
                <div class="rounded-lg border border-gray-300 px-3 py-2"><label class="flex min-h-11 items-center gap-2"><input type="radio" name="basis" value="fixed" class="h-5 w-5 text-emerald-600" @checked($basis === 'fixed')> {{ __('garage_commission.basis.fixed') }}</label><x-form.number name="each" :label="__('garage_commission.fields.each')" class="text-lg" /><div class="mt-2"><x-form.checkbox name="free_counts" :label="__('garage_commission.fields.free_counts')" /></div></div>
                <label class="flex min-h-11 items-center gap-2 rounded-lg border border-gray-300 px-3 py-2"><input type="radio" name="basis" value="none" class="h-5 w-5 text-emerald-600" @checked($basis === 'none')> {{ __('garage_commission.basis.none') }}</label>
            </div>@error('basis')<p class="error">{{ $message }}</p>@enderror</fieldset>
            <div class="grid gap-4 sm:grid-cols-2">
                @if ($names !== [])<x-form.select name="mechanic_id" :label="__('garage_commission.fields.for')" :options="$names" :help="__('garage_commission.for_help')" />@endif
                <x-form.date name="starts_on" :label="__('garage_commission.fields.starts_on')" :value="$today" :help="__('garage_commission.starts_help')" required /></div>
            <button type="submit" class="btn-primary">{{ __('ui.save') }}</button></form>
    @endif
    @if ($rules->isNotEmpty())
        <section class="max-w-3xl"><h2 class="mb-2 font-semibold">{{ __('garage_commission.all') }}</h2><ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rules as $r)
            <li class="flex items-start justify-between gap-3 px-4 py-2.5"><span><span class="font-medium">{{ $r->mechanic?->name ?? __('garage_commission.everybody') }}</span> · {{ $r->text() }}<span class="block text-gray-600">{{ __('garage_commission.from_day', ['day' => Display::date($r->starts_on)]) }}@if ($r->starts_on->toDateString() > $today) · {{ __('garage_commission.later') }}@endif</span></span>
                @if (isset($used[(string) $r->getKey()]))<span class="shrink-0 text-gray-500">{{ __('garage_commission.used') }}</span>
                @elseif ($manage)<form method="POST" action="{{ route('panel.garage_commission.destroy', $r) }}" class="shrink-0">@csrf @method('DELETE')<button type="submit" class="btn-link text-red-700">{{ __('ui.delete') }}</button></form>@endif</li>@endforeach</ul></section>
    @endif
</x-layouts.panel>
