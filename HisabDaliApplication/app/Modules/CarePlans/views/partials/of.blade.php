{{-- M57.03, M58.04 What is due for one flock or one cow, on its own page. Needs $of (LivestockBatch or LivestockUnit). Added by hand (batch 35). --}}
@php
    use App\Modules\CarePlans\Support\CareSettings; use App\Modules\CarePlans\Support\CareTasks; use App\Modules\Livestock\Models\LivestockBatch; use App\Support\Access\Access;
    $carePart = Access::allows('agri.livestock.plan.view');
    $careOpen = $carePart ? CareTasks::of($of)->where('rests', false)->limit(4)->get() : collect();
    $careKey = $of instanceof LivestockBatch ? 'b-'.$of->getKey() : 'u-'.$of->getKey(); $careToday = CareSettings::today();
    $careRuns = $of instanceof LivestockBatch ? $of->operation->status === 'active' : $of->asset->isActive();
@endphp
@if ($carePart)
    <section class="card mb-4" aria-labelledby="care-part">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="care-part" class="font-semibold">{{ __('care_plans.title') }}</h2><a href="{{ route('panel.care_plans.of', $careKey) }}" class="btn-link !px-0 text-sm">{{ __('care_plans.whole_list') }}</a></div>
        @if ($careOpen->isEmpty())
            <p class="mt-1 text-sm text-gray-600">{{ __('care_plans.none_coming') }}</p>
        @else
            <ul class="divide-y divide-gray-100 text-sm">
                @foreach ($careOpen as $t)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <a href="{{ route('panel.care_plans.tasks.show', $t) }}" class="min-w-0"><span class="font-medium">@include('care_plans::partials.day', ['day' => $t->due_on, 'today' => $careToday])</span> · {{ $t->name }}@if ($t->due_on->toDateString() < $careToday) <span class="text-xs text-amber-800">({{ __('care_plans.late') }})</span>@endif</a>
                        @allowed('agri.livestock.record.create')<a href="{{ route('panel.care_plans.give', ['tasks' => [$t->getKey()]]) }}" class="btn-secondary !py-1">{{ __('care_plans.given') }}</a>@endallowed
                    </li>
                @endforeach
            </ul>
        @endif
        @if ($careRuns)
            <div class="mt-3 flex flex-wrap gap-2 text-sm">
                @allowed('agri.livestock.record.create')<a href="{{ route('panel.care_plans.give', ['of' => $careKey]) }}" class="btn-secondary">+ {{ __('care_plans.give.title') }}</a>@endallowed
                @if ($careOpen->isEmpty())@allowed('agri.livestock.plan.manage')<a href="{{ route('panel.care_plans.start', ['of' => $careKey]) }}" class="btn-secondary">{{ __('care_plans.start') }}</a>@endallowed @endif
            </div>
        @endif
    </section>
@endif
