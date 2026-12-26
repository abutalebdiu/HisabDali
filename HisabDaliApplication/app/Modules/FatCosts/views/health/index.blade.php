{{-- M59.02 Treatment, vaccines and worming of a fattening farm (/panel/fat_costs/health). Needs $cows, $cow (one of them, or null), $kind, $today, $waiting (Records::waitingMany), $ill (last treatment of each), $due (CareTasks::due), $records. Added by hand (batch 36). --}}
@php use App\Support\Display; use Carbon\CarbonImmutable; $keep = fn (array $q) => route('panel.fat_costs.health.index', array_filter($q + ['cow' => $cow?->getKey(), 'kind' => $kind], fn ($v) => $v !== null && $v !== '')); @endphp
<x-layouts.panel :title="__('fat_costs.health.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('fat_costs.health.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $cow ? $cow->label() : __('fat_costs.health.intro') }}</p>
    @includeIf('fat_cattle::partials.nav', ['at' => 'costs'])
    <a href="{{ route('panel.fat_costs.index') }}" class="btn-link !px-0 text-sm">← {{ __('fat_costs.title') }}</a>
    @if ($cows->isNotEmpty())
        <div class="mb-4 flex flex-wrap gap-2">@allowed('agri.livestock.record.create')<a href="{{ route('panel.fat_costs.health.create', array_filter(['cow' => $cow?->getKey()])) }}" class="btn-primary">{{ __('dairy_costs.health.write') }}</a>@allowed('agri.livestock.plan.view')<a href="{{ $cow ? route('panel.care_plans.give', ['of' => 'u-'.$cow->getKey()]) : route('panel.care_plans.give') }}" class="btn-secondary">{{ __($cow ? 'care_plans.give.title' : 'fat_costs.health.many') }}</a>@endallowed @endallowed</div>
    @endif
    @php $no = $cows->filter(fn ($u) => isset($waiting['u-'.$u->getKey()])); @endphp
    @if ($no->isNotEmpty())
        <section class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3" aria-labelledby="no-sale"><h2 id="no-sale" class="font-semibold text-red-800">{{ __('fat_costs.health.no_sale') }}</h2>
            <ul class="mt-1 space-y-1 text-sm text-red-800">@foreach ($no as $u)<li><span class="text-base font-medium">{{ $u->label() }}</span>: @foreach ($waiting['u-'.$u->getKey()] as $what => $w){{ $loop->first ? '' : ', ' }}{{ __('dairy_costs.health.no_sale_line', ['what' => __('livestock.waits.'.$what), 'day' => Display::date(CarbonImmutable::parse($w['until']))]) }}@endforeach</li>@endforeach</ul></section>
    @endif
    @if ($due->isNotEmpty())
        <section class="card mb-4" aria-labelledby="health-due"><h2 id="health-due" class="font-semibold">{{ __('dairy_costs.health.due') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($due as $r)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><span class="min-w-0"><span class="font-medium">{{ $r->first->name }}</span> · {{ $r->who }} · @include('care_plans::partials.day', ['day' => $r->due_on, 'today' => $today])@if ($r->late) <span class="text-xs text-amber-800">({{ __('care_plans.late') }})</span>@endif</span>@allowed('agri.livestock.record.create')<a href="{{ route('panel.care_plans.give', ['tasks' => $r->tasks->pluck('id')->all()]) }}" class="btn-secondary !py-1">{{ __($r->n > 1 ? 'care_plans.given_all' : 'care_plans.given') }}</a>@endallowed</li>@endforeach</ul></section>
    @endif
    @if ($ill->isNotEmpty())
        <section class="card mb-4" aria-labelledby="health-ill"><h2 id="health-ill" class="font-semibold">{{ __('dairy_costs.health.ill') }}</h2>
            <ul class="divide-y divide-gray-100 text-sm">@foreach ($ill as $r)<li class="py-2"><a href="{{ route('panel.fat_costs.health.index', ['cow' => $r->livestock_unit_id]) }}"><span class="font-medium">{{ $r->unitRow->label() }}</span> · {{ Display::date($r->done_on) }}<span class="block text-gray-600">{{ implode(' · ', array_filter([$r->detail('seen'), $r->detail('name')])) }}</span></a></li>@endforeach</ul></section>
    @endif
    <section aria-labelledby="health-all"><h2 id="health-all" class="mb-2 font-semibold">{{ $cow ? __('fat_costs.health.history_of', ['cow' => $cow->asset->name]) : __('fat_costs.health.history') }}</h2>
        <div class="mb-2 flex flex-wrap items-center gap-2 text-sm">
            @foreach ([null, 'treatment', 'vaccine', 'worming'] as $k)<a href="{{ $keep(['kind' => $k ?? '']) }}" @if ($k === $kind) aria-current="page" @endif @class(['rounded-full border px-3 py-1.5', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $k === $kind, 'border-gray-200 bg-white text-gray-600' => $k !== $kind])>{{ $k === null ? __('dairy_costs.health.all_kinds') : __('livestock.records.'.$k) }}</a>@endforeach
            @if ($cow)<a href="{{ route('panel.fat_costs.health.index') }}" class="btn-link">{{ __('fat_costs.health.all_cows') }}</a>@elseif ($cows->count() > 1)<form method="GET" action="{{ route('panel.fat_costs.health.index') }}" class="flex gap-2"><select name="cow" class="input !w-auto !py-1.5" aria-label="{{ __('fat_costs.health.animal') }}"><option value="">{{ __('fat_costs.health.all_cows') }}</option>@foreach ($cows as $u)<option value="{{ $u->getKey() }}">{{ $u->label() }}</option>@endforeach</select><button type="submit" class="btn-secondary !py-1.5">{{ __('dairy_costs.health.see') }}</button></form>@endif
        </div>
        @if ($records->isEmpty())<p class="card text-sm text-gray-600">{{ __('dairy_costs.health.none') }}</p>
        @else<ul class="card divide-y divide-gray-100 text-sm">@foreach ($records as $r)@include('dairy_costs::partials.line', ['r' => $r, 'named' => $cow === null])@endforeach</ul><div class="mt-3">{{ $records->links() }}</div>@endif
    </section>
</x-layouts.panel>
