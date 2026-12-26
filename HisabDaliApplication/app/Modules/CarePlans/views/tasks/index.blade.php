{{-- M57.03, M58.04 What is due: late, this week, and the days after (/panel/care_plans). Needs $parts, $typed, $herd, $plans (how many), $today. Added by hand (batch 35). --}}
@php use App\Modules\Livestock\Support\Units; use App\Support\Display; $has = $herd['flocks'] !== [] || $herd['animals']->isNotEmpty(); @endphp
<x-layouts.panel :title="__('care_plans.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('care_plans.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ __('care_plans.intro') }}</p>
    @include('care_plans::partials.farm', ['at' => 'plans'])
    <div class="mb-4 flex flex-wrap gap-2">
        @if ($has)
            @allowed('agri.livestock.record.create')<a href="{{ route('panel.care_plans.give') }}" class="btn-primary">{{ __($herd['animals']->isNotEmpty() ? 'care_plans.give.herd' : 'care_plans.give.title') }}</a><a href="{{ route('panel.care_plans.tasks.create') }}" class="btn-secondary">+ {{ __('care_plans.add') }}</a>@endallowed
            @if ($plans > 0)@allowed('agri.livestock.plan.manage')<a href="{{ route('panel.care_plans.start') }}" class="btn-secondary">{{ __('care_plans.start') }}</a>@endallowed @endif
        @endif
        <a href="{{ route('panel.care_plans.plans.index') }}" class="btn-secondary">{{ __('care_plans.plans_title') }}</a>
    </div>

    @if ($parts->isEmpty() && $typed->isEmpty())
        <div class="card text-gray-600"><p>{{ __($plans === 0 ? 'care_plans.nothing_yet' : 'care_plans.nothing_due') }}</p></div>
    @endif
    @foreach (['late', 'week', 'later'] as $part)
        @if (isset($parts[$part]))
            <section class="mb-5" aria-labelledby="care-{{ $part }}">
                <h2 id="care-{{ $part }}" @class(['mb-2 font-semibold', 'text-amber-800' => $part === 'late'])>{{ __('care_plans.'.$part) }}</h2>
                <ul class="space-y-2">
                    @foreach ($parts[$part] as $r)
                        <li class="card !p-3 text-sm">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="min-w-0"><p class="text-base font-medium">{{ $r->first->name }}</p>
                                    <p class="text-gray-600">@include('care_plans::partials.day', ['day' => $r->due_on, 'today' => $today]) · {{ $r->who }}@if ($r->first->how) · {{ $r->first->how }}@endif</p></div>
                                @allowed('agri.livestock.record.create')<a href="{{ route('panel.care_plans.give', ['tasks' => $r->tasks->modelKeys()]) }}" class="btn-primary">{{ __($r->n > 1 ? 'care_plans.given_all' : 'care_plans.given') }}</a>@endallowed
                            </div>
                            @if ($r->n > 1)
                                <details class="mt-2"><summary class="cursor-pointer text-emerald-700">{{ __('care_plans.to_whom') }}</summary>
                                    <ul class="mt-1 grid gap-1 sm:grid-cols-2">@foreach ($r->tasks as $t)<li><a href="{{ route('panel.care_plans.tasks.show', $t) }}" class="hover:underline">{{ $t->who() }}</a></li>@endforeach</ul></details>
                            @else
                                <a href="{{ route('panel.care_plans.tasks.show', $r->first) }}" class="btn-link mt-1 !px-0 text-sm">{{ __('care_plans.other_day') }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @endforeach
    @if ($typed->isNotEmpty())
        <section class="mb-5" aria-labelledby="care-typed"><h2 id="care-typed" class="mb-2 font-semibold">{{ __('care_plans.typed') }}</h2>
            <ul class="card divide-y divide-gray-100 text-sm">
                @foreach ($typed as $t)<li class="flex flex-wrap items-center justify-between gap-2 py-2"><a href="{{ route('panel.livestock.records.show', $t) }}" class="min-w-0"><span class="font-medium">@include('care_plans::partials.day', ['day' => $t->next_on, 'today' => $today])</span> · {{ $t->detail('name', '') }} · {{ $t->batch ? $t->unitRow->asset->name.': '.$t->batch->operation->title : $t->unitRow->label() }}</a>
                    @allowed('agri.livestock.record.create')<a href="{{ route('panel.livestock.records.create', ['of' => Units::key($t->unitRow, $t->batch), 'kind' => $t->kind, 'answers' => $t->getKey()]) }}" class="btn-secondary !py-1">{{ __('care_plans.given') }}</a>@endallowed</li>@endforeach
            </ul>
        </section>
    @endif
    <p class="text-xs text-gray-500">{{ __('care_plans.check') }}</p>
</x-layouts.panel>
