{{-- M73.02, M74.02 Taking fees (/panel/school_fees, /panel/coaching_fees): find somebody, taken today, is the month set? Needs what EduFeeController::index gives. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\FlatCharges\Support\Rates as Months; use App\Support\Display; $k = $school ? 'school' : 'coaching'; $came = array_sum(array_column($takings, 'paisa')); @endphp
<x-layouts.panel :title="__('edu_fees.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('edu_fees.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('edu_fees.help') }}</p>
    @include('edu_fees::partials.nav')
    @if (! $heads)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('edu_fees.none_yet') }} @if ($may['manage'])<a href="{{ $to('fee_heads.create') }}" class="underline">{{ __('edu_fees.buttons.head') }}</a>@endif</p>
    @elseif ($hasRate && $run === null)<p class="mb-3 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('edu_fees.month.not_set', ['month' => Months::month($month)]) }} @if ($may['manage'])<a href="{{ $to('fees.month') }}" class="underline">{{ __('edu_fees.buttons.month') }}</a>@endif</p>@endif
    <form method="POST" action="{{ $to('fees.find') }}" class="card mb-4 max-w-3xl space-y-3" role="search">@csrf
        <div class="grid gap-3 sm:grid-cols-2"><div><label for="f_group" class="label">{{ __('edu_fees.group.'.$k) }}</label><select id="f_group" name="group" class="input"><option value="">{{ __('edu_fees.every.'.$k) }}</option>@foreach ($groups as $id => $name)<option value="{{ $id }}" @selected($group === (string) $id)>{{ $name }}</option>@endforeach</select></div>
            <div><label for="f_q" class="label">{{ __($may['students'] ? 'edu_fees.search' : 'edu_fees.search_roll') }}</label><input type="search" id="f_q" name="q" value="{{ $words }}" class="input !text-lg" autocomplete="off"></div></div>
        <button type="submit" class="btn-primary">{{ __('ui.search') }}</button>
    </form>
    @if ($asked)
        @if ($found->isEmpty())<p class="card mb-4 max-w-3xl text-gray-600">{{ __('ui.no_match') }}</p>@else
            <ul class="card mb-4 max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($found as $s)@php $st = $states[(string) $s->getKey()]; @endphp
                <li class="flex items-center gap-3 px-4 py-3"><a href="{{ $to('fees.student', $s) }}" class="min-w-0 flex-1"><strong class="text-base text-emerald-800">{{ $who($s) }}</strong><span class="block text-gray-600">{{ $s->plain() }}@if (! $s->isHere()) · {{ __('edu_fees.gone') }}@endif</span>
                    <span @class(['block tabular-nums', 'font-medium text-amber-800' => $st['late'] > 0])>{{ $st['owed'] > 0 ? __('edu_fees.owes', ['sum' => SheetList::sum($st['owed'])]) : __('edu_fees.owes_nothing') }}</span></a>
                    @if ($may['take'])<a href="{{ $to('fees.take', $s->party_id) }}" class="btn-primary shrink-0">{{ __('edu_fees.buttons.take') }}</a>@endif</li>
            @endforeach</ul>
        @endif
    @endif
    <section class="card max-w-3xl"><h2 class="text-sm text-gray-600">{{ __('edu_fees.today') }}</h2><p class="text-2xl font-semibold tabular-nums">{{ SheetList::sum($came) }}</p>
        @if ($takings === [])<p class="text-sm text-gray-600">{{ __('edu_fees.today_none') }}</p>@else @include('edu_fees::partials.takings')@endif</section>
    @if ($run)<p class="help mt-3 max-w-3xl">{{ __('edu_fees.month.ran', ['month' => Months::month($month), 'date' => Display::date($run->ran_at->timezone('Asia/Dhaka')), 'who' => $run->runner?->name ?? __('edu_fees.month.itself')]) }}</p>@endif
</x-layouts.panel>
