{{-- M73.02, M74.02 Who owes how much, by class or batch, the oldest first. Needs what EduFeeController::dues gives. Added by hand (batch 43). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Support\Display; $k = $school ? 'school' : 'coaching'; $with = array_filter(['group' => $group]); @endphp
<x-layouts.panel :title="__('edu_fees.dues.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('edu_fees.dues.title') }}</h1><p class="mb-3 mt-1 max-w-3xl text-sm text-gray-600">{{ __('edu_fees.dues.help') }}</p>
    @include('edu_fees::partials.nav')
    <form method="GET" action="{{ $to('fees.dues') }}" class="mb-3 flex flex-wrap items-end gap-2"><div><label for="f_group" class="label">{{ __('edu_fees.group.'.$k) }}</label><select id="f_group" name="group" class="input"><option value="">{{ __('edu_fees.every.'.$k) }}</option>@foreach ($groups as $id => $name)<option value="{{ $id }}" @selected($group === (string) $id)>{{ $name }}</option>@endforeach</select></div><button type="submit" class="btn-secondary">{{ __('edu_fees.buttons.show') }}</button></form>
    @if ($rows->isEmpty())<p class="card max-w-3xl text-gray-600">{{ __('edu_fees.dues.none') }}</p>@else
        <p class="mb-2 font-medium">{{ __('edu_fees.dues.total', ['n' => Display::number($n), 'sum' => SheetList::sum($owed)]) }}</p>
        @foreach ($rows as $label => $list)
            <h2 class="mb-1 mt-3 text-sm font-semibold text-gray-700">{{ $label }}: {{ SheetList::sum((int) $list->sum('owed')) }}</h2>
            <ul class="card max-w-3xl divide-y divide-gray-100 !p-0 text-sm">@foreach ($list as $r)<li class="flex items-center gap-3 px-4 py-3"><a href="{{ $to('fees.student', $r->student) }}" class="min-w-0 flex-1"><strong class="text-base text-emerald-800">{{ $who($r->student) }}</strong><span class="block text-gray-600">{{ $r->student->plain() }}@if (! $r->student->isHere()) · {{ __('edu_fees.gone') }}@endif</span><span class="block text-gray-600">{{ __('edu_fees.dues.since', ['date' => SheetList::date($r->since)]) }}@if ($r->months > 0), {{ __('edu_fees.dues.months', ['n' => Display::number($r->months)]) }}@endif</span></a>
                <span class="shrink-0 text-right"><strong @class(['tabular-nums', 'text-amber-800' => $r->late > 0])>{{ SheetList::sum($r->owed) }}</strong>@if ($may['take'])<a href="{{ $to('fees.take', $r->student->party_id) }}" class="mt-1 block underline">{{ __('edu_fees.buttons.take') }}</a>@endif</span></li>@endforeach</ul>
        @endforeach
        <p class="mt-3 flex flex-wrap gap-2"><a href="{{ $to('fees.dues.print', $with) }}" class="btn-secondary">{{ __('edu_fees.buttons.print') }}</a>@if ($excel)<a href="{{ $to('fees.dues.print', $with + ['export' => 'xlsx']) }}" class="btn-secondary">Excel</a>@endif</p><p class="help mt-2 max-w-3xl">{{ __('edu_fees.dues.private') }}</p>
    @endif
</x-layouts.panel>
