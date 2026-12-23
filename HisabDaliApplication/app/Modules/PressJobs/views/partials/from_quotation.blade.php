{{-- M46.01 On the page of a quotation of a press (and of its estimate): the job of each line, or the button that makes it once the customer has agreed. Needs $quotation; $bare = only the buttons. Added by hand (batch 28). --}}
@php
    use App\Modules\PressEstimates\Models\PressEstimate; use App\Modules\PressJobs\Support\Jobs; use App\Support\Access\Access;
    $made = Jobs::ofQuotation($quotation); $agreed = Jobs::agreed($quotation); $lines = $quotation->lines; $bare ??= false;
    $behind = $bare ? collect() : PressEstimate::query()->where('quotation_id', $quotation->getKey())->orderBy('serial')->get();
    $left = $agreed && Access::allows('service.press.job.create') ? $lines->reject(fn ($l) => isset($made[$l->line_no])) : collect();
@endphp
@if (! $bare && ($behind->isNotEmpty() || $made !== [] || $left->isNotEmpty()))
    <section class="card space-y-2"><h2 class="font-semibold">{{ __('press_estimates.job.title') }}</h2>
        @if ($behind->isNotEmpty())@allowed('service.press.estimate.view')<p class="text-sm">{{ __('press_estimates.quote.from') }}: @foreach ($behind as $one)<a href="{{ route('panel.press_estimates.show', $one) }}" class="underline">{{ $one->number() }}</a>@unless ($loop->last), @endunless @endforeach</p>@endallowed @endif
        @foreach ($made as $job)<p class="text-sm"><a href="{{ route('panel.press_jobs.show', $job) }}" class="underline">{{ $job->number() }}, {{ $job->name }}</a> · {{ $job->stateLabel() }}</p>@endforeach
        @foreach ($left as $line)<div>@if ($lines->count() > 1)<p class="text-sm text-gray-600">{{ $line->description }}</p>@endif<a href="{{ route('panel.press_jobs.create', ['quotation' => $quotation->getKey(), 'line' => $line->line_no]) }}" class="btn-primary w-full justify-center">{{ __('press_estimates.job.make_line') }}</a></div>@endforeach
    </section>
@elseif ($bare)
    @foreach ($left as $line)<a href="{{ route('panel.press_jobs.create', ['quotation' => $quotation->getKey(), 'line' => $line->line_no]) }}" class="btn-primary">{{ __('press_estimates.job.make_line') }}@if ($lines->count() > 1) ({{ \Illuminate\Support\Str::limit($line->description, 40) }})@endif</a>@endforeach
@endif
