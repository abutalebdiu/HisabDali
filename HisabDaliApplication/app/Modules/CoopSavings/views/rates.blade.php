{{-- M49.02 How much everybody saves: the same for many in one press (/panel/coop_savings/rates). Needs what RateController::index gives. Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\Ledger\Support\Money; use App\Support\Display; $picked = old('pick'); $freqs = ['weekly' => __('regular_dues.freqs.weekly'), 'monthly' => __('regular_dues.freqs.monthly')]; @endphp
<x-layouts.panel :title="__('coop_savings.rates.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('coop_savings.rates.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('coop_savings.rates.help') }}</p>
    @include('coop_savings::partials.nav')
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('coop_savings.sheet.nobody') }}</p>@else
    <form method="POST" action="{{ route('panel.coop_savings.rates.store') }}" class="max-w-3xl space-y-3" novalidate>@csrf
        <div class="card grid gap-3 sm:grid-cols-3">
            <x-form.number name="sum" :label="__('coop_savings.fields.each')" :value="$usual ? preg_replace('/\.00$/', '', Money::toTaka($usual)) : null" required />
            <x-form.select name="freq" :label="__('coop_savings.fields.freq')" :options="$freqs" :value="$freq" required />
            <x-form.date name="from" :label="__('coop_savings.fields.from')" :value="$today" required />
            <label class="flex items-center gap-2 text-sm sm:col-span-3"><input type="checkbox" name="usual" value="1" class="h-5 w-5 rounded border-gray-300 text-emerald-600" @checked($picked === null ? $usual === null : (bool) old('usual'))> {{ __('coop_savings.rates.usual') }}</label>
            <p class="help sm:col-span-3">{{ __('coop_savings.rates.from_help') }}</p>
        </div>
        @error('pick')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
        <p class="text-sm" id="pick_all" hidden><button type="button" class="btn-link" data-all="1">{{ __('coop_savings.rates.all') }}</button><button type="button" class="btn-link" data-all="0">{{ __('coop_savings.rates.nobody') }}</button></p>
        <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $r) @php $plan = $r->state['now'] ?? null; @endphp
            <li class="flex items-center gap-3 px-4 py-3"><input type="checkbox" name="pick[]" value="{{ $r->id }}" id="pick_{{ $r->id }}" class="h-6 w-6 rounded border-gray-300 text-emerald-600" @checked($picked === null ? $plan === null : in_array($r->id, (array) $picked, true))>
                <label for="pick_{{ $r->id }}" class="min-w-0 flex-1"><span class="font-medium">{{ $r->number ? Display::number($r->number).'. ' : '' }}{{ $r->name }}</span><span @class(['block', 'text-gray-600' => $plan, 'text-amber-800' => ! $plan])>{{ SheetList::rate($plan) }}@if ($r->second) · {{ $r->second['name'] }}: {{ SheetList::rate($r->second['now']) }}@endif</span></label>
                <a href="{{ route('panel.coop_savings.member', $r->id) }}" class="btn-link shrink-0">{{ __('coop_savings.rates.one') }}</a></li>
        @endforeach</ul>
        <div class="card sticky bottom-2 shadow-lg"><button type="submit" class="btn-primary">{{ __('coop_savings.buttons.rates') }}</button></div>
    </form>
    <script>(() => { const p = document.getElementById('pick_all'); p.hidden = false; p.addEventListener('click', (e) => { if (e.target.dataset.all) document.querySelectorAll('input[name="pick[]"]').forEach((b) => { b.checked = e.target.dataset.all === '1'; }); }); })();</script>
    @endif
</x-layouts.panel>
