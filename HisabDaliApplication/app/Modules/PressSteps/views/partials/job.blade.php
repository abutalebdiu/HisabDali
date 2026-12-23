{{-- M46.03 On the page of a job: its steps, one big button for the next, one step back. Needs $job. Added by hand (batch 29). --}}
@php
    use App\Modules\PressJobs\Models\PressJob; use App\Modules\PressSteps\Support\{JobSteps, Steps}; use App\Support\Access\{Access, CurrentBusiness}; use App\Support\Display; use App\Modules\LaundryPrices\Support\LaundryWords;
    $rows = JobSteps::of($job)->load('doneBy:id,name'); $toDo = in_array($job->state, PressJob::TO_DO, true); $may = Access::allows('service.press.step.manage');
    $list = $rows->isEmpty() && $toDo ? Steps::forKind(CurrentBusiness::get(), $job->kind) : collect();
    $at = $toDo ? JobSteps::current($rows) : null; $next = $at ? JobSteps::next($rows) : null; $asks = $toDo && $may ? JobSteps::asks($job, PressJob::ACTIVE, $rows) : null;
    $when = fn ($t) => Display::date($t->timezone('Asia/Dhaka')).', '.LaundryWords::time($t);
@endphp
@if ($rows->isNotEmpty() || $list->isNotEmpty())
<section class="card mb-4 max-w-3xl" id="steps"><h2 class="font-semibold">{{ __('press_steps.title') }}</h2>
    @if ($rows->isNotEmpty())
        <ol class="mt-2 divide-y divide-gray-100">@foreach ($rows as $row)<li class="flex items-start gap-3 py-1.5"><span @class(['mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full border text-xs', 'border-emerald-600 bg-emerald-600 text-white' => $row->done_at, 'border-emerald-600 font-semibold text-emerald-800' => ! $row->done_at && $row->started_at, 'border-gray-300 text-gray-500' => ! $row->done_at && ! $row->started_at])>{{ Display::number($row->sort) }}</span>
            <span><span @class(['font-semibold' => $at && $row->is($at) && $job->state === PressJob::ACTIVE])>{{ $row->name }}</span>
                <span class="block text-xs text-gray-600">@if ($row->done_at){{ __('press_steps.done_line', ['who' => $row->doneBy?->name ?? '-', 'when' => $when($row->done_at)]) }}@elseif ($row->started_at){{ __('press_steps.since', ['when' => $when($row->started_at)]) }}@elseif ($toDo){{ __('press_steps.to_come') }}@else{{ __('press_steps.not_written') }}@endif @if ($row->start_note && $row->isFixed()) · {{ __('press_steps.note', ['why' => $row->start_note]) }}@endif</span></span></li>@endforeach</ol>
    @elseif ($job->state === PressJob::PLANNED)<p class="mt-1 text-sm text-gray-700">{{ __('press_steps.will_get', ['steps' => $list->pluck('name')->implode(', ')]) }}</p>
    @else<p class="mt-1 text-sm text-gray-700">{{ __('press_steps.none_job') }}</p>@endif
    @if ($may)
        @if ($toDo && $asks['refused'])<p class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ __('press_steps.ask.refused') }}</p>@endif
        @if ($job->state === PressJob::PLANNED && ! $asks['refused'])
            <form method="POST" action="{{ route('panel.press_steps.begin', $job) }}" class="mt-3 space-y-3">@csrf @include('press_steps::partials.asks')<button type="submit" class="btn-primary !py-3 text-base">{{ __('press_steps.begin') }}</button></form>
        @elseif ($job->state === PressJob::ACTIVE && $at && ! $asks['refused'])
            <form method="POST" action="{{ route('panel.press_steps.done', $job) }}" class="mt-3 space-y-3">@csrf<input type="hidden" name="step" value="{{ $at->getKey() }}">@include('press_steps::partials.asks')<button type="submit" class="btn-primary !py-3 text-base">{{ $next ? __('press_steps.next', ['step' => $next->name]) : __('press_steps.last') }}</button></form>
        @endif
        <div class="mt-3 flex flex-wrap gap-3 text-sm">
            @if ($rows->isNotEmpty() && in_array($job->state, [PressJob::ACTIVE, PressJob::READY], true))<form method="POST" action="{{ route('panel.press_steps.back', $job) }}">@csrf @if ($job->state === PressJob::ACTIVE)<input type="hidden" name="step" value="{{ $at?->getKey() }}">@endif<button type="submit" class="btn-secondary">{{ __('press_steps.back') }}</button></form>@endif
            @if ($toDo)<a href="{{ route('panel.press_steps.job', $job) }}" class="btn-secondary">{{ __($rows->isEmpty() && $job->state === PressJob::ACTIVE ? 'press_steps.give' : 'press_steps.arrange') }}</a>@endif
        </div>
        @error('steps')<p class="error">{{ $message }}</p>@enderror
    @endif
</section>
@endif
