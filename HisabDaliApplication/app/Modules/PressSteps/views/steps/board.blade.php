{{-- M46.03 The board of the workshop (/panel/press_steps?step=…): jobs by the step they are in, one big button each. Never a price. Needs $board, $at (one step or null), $any. Added by hand (batch 29). --}}
@php
    use App\Modules\PressJobs\Models\PressJob; use App\Modules\PressSteps\Support\{JobSteps, StepBoard}; use App\Support\Access\Access; use App\Support\Display;
    $may = Access::allows('service.press.step.manage'); $name = fn (string $k) => match ($k) { StepBoard::WAITING => __('press_steps.board.waiting'), StepBoard::NONE => __('press_steps.board.none'), default => $board[$k]['name'] };
    $empty = collect($board)->every(fn ($p) => $p['jobs']->isEmpty()); $shown = $at === null ? array_filter($board, fn ($p) => $p['jobs']->isNotEmpty()) : [$at => $board[$at]];
@endphp
<x-layouts.panel :title="__('press_steps.title')">
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('press_steps.title') }}</h1>
        <div class="flex flex-wrap gap-2">@if ($any)@allowed('service.press.job.manage')<a href="{{ route('panel.press_steps.list') }}" class="btn-secondary">{{ __('press_steps.list') }}</a>@endallowed @endif @allowed('service.press.rate.manage')<a href="{{ route('panel.press_steps.settings') }}" class="btn-secondary">{{ __('press_steps.settings.short') }}</a>@endallowed</div></div>
    @include('press_rates::partials.nav', ['at' => 'steps'])
    @if (! $any)
        <section class="card mb-4 max-w-3xl space-y-3"><p>{{ __('press_steps.empty') }}</p><p class="text-sm text-gray-700">{{ collect(config('hisabdali.press.steps'))->pluck(app()->getLocale() === 'en' ? 'en' : 'bn')->implode(', ') }}</p>
            @allowed('service.press.job.manage')<div class="flex flex-wrap gap-2"><form method="POST" action="{{ route('panel.press_steps.usual') }}">@csrf<button type="submit" class="btn-primary !py-3 text-base">{{ __('press_steps.usual') }}</button></form><a href="{{ route('panel.press_steps.create') }}" class="btn-secondary !py-3">{{ __('press_steps.own') }}</a></div>@else<p class="help">{{ __('press_steps.empty_ask') }}</p>@endallowed</section>
    @else
        <nav class="mb-4 flex flex-wrap gap-2 text-sm" aria-label="{{ __('press_steps.pick') }}"><a href="{{ route('panel.press_steps.index') }}" @if ($at === null) aria-current="page" @endif @class(['rounded-full border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $at === null, 'border-gray-200 bg-white text-gray-600' => $at !== null])>{{ __('press_steps.board.all') }}</a>@foreach ($board as $key => $part)<a href="{{ route('panel.press_steps.index', ['step' => $key]) }}" @if ($key === $at) aria-current="page" @endif @class(['rounded-full border px-3 py-2', 'border-emerald-600 bg-emerald-50 font-medium text-emerald-800' => $key === $at, 'border-gray-200 bg-white text-gray-600' => $key !== $at])>{{ $name($key) }} ({{ Display::number($part['jobs']->count()) }})</a>@endforeach</nav>
    @endif
    @if ($empty)<p class="card max-w-3xl text-gray-600">{{ __('press_jobs.board_empty') }}</p>@endif
    @foreach ($shown as $key => $part)
        <section class="mb-5 max-w-3xl" aria-labelledby="step-{{ $loop->index }}"><h2 id="step-{{ $loop->index }}" class="mb-2 font-semibold">{{ $name($key) }} ({{ Display::number($part['jobs']->count()) }})</h2>
            @if ($part['jobs']->isEmpty())<p class="card text-gray-600">{{ __('press_steps.board.nothing') }}</p>@endif
            <ul class="space-y-3">@foreach ($part['jobs'] as $job)@php $now = JobSteps::current($job->steps); $next = JobSteps::next($job->steps); @endphp
                <li @class(['card !p-4', 'border-red-300' => $job->isLate()])>
                    <a href="{{ route('panel.press_jobs.show', $job) }}" class="block"><span class="font-medium text-emerald-800">{{ $job->name }}</span> @if ($job->urgent)<span class="rounded bg-red-100 px-1.5 py-0.5 text-xs font-medium text-red-800">{{ __('press_jobs.urgent') }}</span>@endif
                        <span class="block text-sm text-gray-600">{{ $job->number() }} · {{ $job->customer_name }} · {{ __('press_estimates.pieces', ['n' => Display::number($job->quantity)]) }}</span>
                        @if ($job->size || $job->paper || $job->colours)<span class="block text-sm text-gray-600">{{ implode(' · ', array_filter([$job->size, $job->paper, $job->colours])) }}</span>@endif
                        <span @class(['block text-sm', 'font-medium text-red-700' => $job->isLate(), 'text-gray-600' => ! $job->isLate()])>{{ __('press_jobs.due_line', ['when' => $job->dueText()]) }}@if ($job->isLate()) · {{ __('press_jobs.board.late') }}@endif</span></a>
                    @if ($may && $job->state === PressJob::PLANNED && $any)<form method="POST" action="{{ route('panel.press_steps.begin', $job) }}" class="mt-3">@csrf<input type="hidden" name="board" value="1"><input type="hidden" name="at" value="{{ $at }}"><button type="submit" class="btn-primary w-full justify-center !py-3 text-base">{{ __('press_steps.begin') }}</button></form>
                    @elseif ($may && $now && $job->state === PressJob::ACTIVE)<form method="POST" action="{{ route('panel.press_steps.done', $job) }}" class="mt-3">@csrf<input type="hidden" name="board" value="1"><input type="hidden" name="at" value="{{ $at }}"><input type="hidden" name="step" value="{{ $now->getKey() }}"><button type="submit" class="btn-primary w-full justify-center !py-3 text-base">{{ $next ? __('press_steps.next', ['step' => $next->name]) : __('press_steps.last') }}</button></form>
                    @elseif ($may && $any && $key === StepBoard::NONE)<a href="{{ route('panel.press_steps.job', $job) }}" class="btn-secondary mt-3">{{ __('press_steps.give') }}</a>@endif
                </li>@endforeach</ul></section>
    @endforeach
</x-layouts.panel>
