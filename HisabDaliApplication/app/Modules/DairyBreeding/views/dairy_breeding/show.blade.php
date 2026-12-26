{{-- M58.03 One cow: how she stands, what can be written now, what comes, her own numbers, all rounds, taking back the last step. Needs $cow, $state, $rounds, $last, $numbers, $days, $fits, $knows, $steps, $calves, $undoes, $seesMoney. Added by hand (batch 35). --}}
@php
    use App\Modules\DairyBreeding\Models\DairyBreeding; use App\Modules\DairyBreeding\Support\BreedingSettings as S; use App\Modules\Ledger\Support\Money; use App\Support\Display; use Carbon\CarbonImmutable;
    $d = fn ($x) => $x === null ? '' : Display::date($x instanceof \DateTimeInterface ? $x : CarbonImmutable::parse($x)); $n = fn (int $i) => Display::number($i);
    $facts = ['heat' => (int) S::get('heat_days'), 'from' => $n((int) S::get('heat_from')), 'to' => $n((int) S::get('heat_to')), 'check' => $n((int) S::get('check_days')), 'due' => $n((int) S::get('due_days')), 'dry' => $n((int) S::get('dry_days'))]; $facts['heat'] = $n($facts['heat']);
@endphp
<x-layouts.panel :title="__('dairy_breeding.title').': '.$cow->asset->name">
    <a href="{{ route('panel.dairy_breeding.index') }}" class="btn-link !px-0">← {{ __('dairy_breeding.title') }}</a>
    <div class="mb-3 mt-1 flex flex-wrap items-center justify-between gap-2"><h1 class="text-xl font-semibold sm:text-2xl">{{ $cow->asset->name }}@if ($cow->tag) <span class="text-base font-normal text-gray-600">{{ $cow->tag }}</span>@endif</h1>
        @if (Route::has('panel.dairy_cows.show'))<a href="{{ route('panel.dairy_cows.show', $cow) }}" class="btn-link">{{ __('dairy_breeding.to_cow') }}</a>@endif</div>
    @if (! $fits)<p class="card max-w-2xl text-gray-600">{{ __('dairy_breeding.errors.not_cow') }}</p>@else
        <section class="card mb-4 max-w-3xl">@include('dairy_breeding::partials.state')
            @if ($days !== [])<ul class="mt-3 divide-y divide-gray-100 border-t border-gray-100 text-sm">@foreach ($days as $x)<li class="flex justify-between gap-3 py-2"><span>{{ __('dairy_breeding.days.'.$x['step']) }}</span><span class="shrink-0 text-right">{{ $x['step'] === 'heat' ? $d(S::after($x['on'], (int) S::get('heat_from') - (int) S::get('heat_days'))).' - '.$d(S::after($x['on'], (int) S::get('heat_to') - (int) S::get('heat_days'))) : $d($x['on']) }}</span></li>@endforeach</ul>@endif
        </section>
        @if ($steps !== [])
            <div class="mb-4 grid max-w-3xl grid-cols-2 gap-2 sm:grid-cols-3">@foreach ($steps as $i => $step)<a href="{{ route('panel.dairy_breeding.create', [$cow, $step]) }}" @class(['justify-center !py-3 text-center', 'btn-primary' => $i === 0, 'btn-secondary' => $i > 0])>{{ __('dairy_breeding.buttons.'.$step) }}</a>@endforeach</div>
        @endif
        <details class="mb-4 max-w-3xl text-sm text-gray-700"><summary class="cursor-pointer">{{ __('dairy_breeding.where_from') }}</summary>
            @if ($knows)<ul class="ml-5 mt-2 list-disc space-y-1">@foreach (['heat', 'check', 'due', 'dry'] as $f)<li>{{ __('dairy_breeding.facts.'.$f, $facts) }}</li>@endforeach</ul>@else<p class="mt-2">{{ __('dairy_breeding.facts.other') }}</p>@endif
            <p class="mt-2">{{ __('dairy_breeding.facts.ask') }}</p></details>
        @if ($numbers['calvings'] !== [] || $numbers['services'] !== [])
            <section class="card mb-4 max-w-3xl text-sm" aria-labelledby="b-numbers"><h2 id="b-numbers" class="mb-1 font-semibold">{{ __('dairy_breeding.numbers.title') }}</h2>
                @if ($numbers['services'] !== [])<p>{{ __('dairy_breeding.numbers.services', ['list' => implode(', ', array_map($n, $numbers['services']))]) }}</p>@endif
                @if ($numbers['gap'])<p>{{ __('dairy_breeding.numbers.gap', ['n' => $n($numbers['gap'])]) }}</p>@endif
                <ul class="divide-y divide-gray-100">@foreach ($numbers['calvings'] as $c)<li class="flex justify-between gap-3 py-2"><span>{{ __('dairy_breeding.numbers.calved', ['day' => $d($c['on'])]) }}</span>@if ($c['gap'])<span class="text-gray-600">{{ __('dairy_breeding.numbers.after', ['n' => $n($c['gap'])]) }}</span>@endif</li>@endforeach</ul></section>
        @endif
        <h2 class="mb-2 text-lg font-semibold">{{ __('dairy_breeding.history') }}</h2>
        @if ($rounds->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('dairy_breeding.nothing_yet') }}</p>@endif
        <ol class="max-w-3xl space-y-3">
            @foreach ($rounds as $r)
                <li class="card text-sm"><p class="font-semibold">{{ __('dairy_breeding.results.'.($r->served_on === null && in_array($r->result, [DairyBreeding::OPEN, DairyBreeding::EMPTY], true) ? 'heat' : $r->result)) }}@if ($r->result_on && $r->served_on !== null || $r->result === DairyBreeding::CALVED) <span class="font-normal text-gray-600">{{ $d($r->result_on) }}</span>@endif</p>
                    <ul class="mt-1 space-y-0.5 text-gray-700">
                        @if ($r->heat_on)<li>{{ __('dairy_breeding.line.heat', ['day' => $d($r->heat_on)]) }}</li>@endif
                        @if ($r->served_on)<li>{{ __('dairy_breeding.line.served', ['day' => $d($r->served_on), 'way' => $r->way ? __('dairy_breeding.ways.'.$r->way) : __('dairy_breeding.ways.other')]) }}@if ($r->semen): {{ $r->semen }}@endif @if ($r->by_whom) · {{ $r->by_whom }}@endif @if ($seesMoney && $r->record?->cost_paisa) · {{ Money::show($r->record->cost_paisa) }}@endif</li>@endif
                        @if ($r->checked_on)<li>{{ __('dairy_breeding.line.checked', ['day' => $d($r->checked_on)]) }}</li>@endif
                        @if ($r->expected_on && $r->result !== DairyBreeding::CALVED)<li>{{ __('dairy_breeding.line.expected', ['day' => $d($r->expected_on)]) }}</li>@endif
                        @if ($r->dried_on)<li>{{ __('dairy_breeding.line.dried', ['day' => $d($r->dried_on)]) }}</li>@endif
                        @if ($r->result === DairyBreeding::CALVED)
                            @foreach ($r->calves as $id)@if ($calf = $calves->get($id))<li>{{ __('dairy_breeding.calf.'.($calf->sex ?? 'any')) }}: @if (Route::has('panel.dairy_cows.show'))<a href="{{ route('panel.dairy_cows.show', $calf) }}" class="underline">{{ $calf->asset->name }}</a>@else{{ $calf->asset->name }}@endif</li>@endif @endforeach
                            @if ($r->birth?->detail('dead_born'))<li>{{ __('dairy_breeding.line.dead', ['n' => $n((int) $r->birth->detail('dead_born'))]) }}</li>@endif
                        @endif
                        @if ($r->note)<li>{{ $r->note }}</li>@endif
                    </ul></li>
            @endforeach
        </ol>
        @if ($undoes)
            <details class="card mt-4 max-w-3xl" @if ($errors->any()) open @endif><summary class="cursor-pointer font-medium text-red-700">{{ __('dairy_breeding.undo', ['what' => __('dairy_breeding.steps.'.$undoes)]) }}</summary>
                <form method="POST" action="{{ route('panel.dairy_breeding.undo', $cow) }}" class="mt-3 space-y-3" novalidate>@csrf
                    @error('form')<p class="error">{{ $message }}</p>@enderror @error('unit')<p class="error">{{ $message }}</p>@enderror
                    <x-form.textarea name="reason" :label="__('dairy_breeding.fields.reason')" required maxlength="200" :help="__('dairy_breeding.help.undo_'.(in_array($undoes, ['calve', 'serve'], true) ? $undoes : 'any'))" />
                    <button type="submit" class="btn-danger">{{ __('dairy_breeding.undo_button') }}</button></form></details>
        @endif
    @endif
</x-layouts.panel>
