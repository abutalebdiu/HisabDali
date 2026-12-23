{{-- M46.05 On the page of a job: what of it was given outside. The cost only for who may see bills. Needs $job. Added by hand (batch 29). --}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\PressOutside\Models\PressOutsideRow; use App\Modules\PressOutside\Models\PressOutsideWork; use App\Modules\PressOutside\Support\Outside; use App\Support\Access\Access; use App\Support\Display;
    $outsideRows = PressOutsideRow::query()->where('job_id', $job->getKey())->whereHas('work', fn ($q) => $q->where('state', '<>', PressOutsideWork::CANCELLED))->with(['work.party', 'backs'])->orderByDesc('created_at')->limit(20)->get(); $gives = $job->state !== 'cancelled' && Access::allows('service.press.outside.create'); $outsideCost = Outside::seesMoney() ? Outside::figures($job)['cost'] : 0; $n = fn (int $x) => Display::quantity($x);
@endphp
@if ($outsideRows->isNotEmpty() || $gives || $outsideCost !== 0)
    <section id="outside" class="card mb-4 max-w-3xl"><h2 class="font-semibold">{{ __('press_outside.title') }}</h2>
        @if ($outsideRows->isEmpty())<p class="mt-1 text-sm text-gray-600">{{ __('press_outside.job_none') }}</p>
        @else<ul class="mt-1 divide-y divide-gray-100">@foreach ($outsideRows as $r)<li><a href="{{ route('panel.press_outside.show', $r->work) }}" class="flex items-start justify-between gap-3 py-2 hover:bg-gray-50"><span class="min-w-0"><span class="block break-words">{{ $r->what }}</span><span class="block text-xs text-gray-600">{{ $r->work->party->name }} · {{ __('press_outside.went', ['n' => $n($r->sent)]) }}, {{ __('press_outside.good', ['n' => $n($r->good())]) }}@if ($r->spoilt() > 0), {{ __('press_outside.spoilt', ['n' => $n($r->spoilt())]) }}@endif</span></span>
            <span @class(['shrink-0 text-right text-sm', 'font-medium text-red-700' => $r->work->isLate() && $r->open() > 0])>@if ($r->work->isOut() && $r->open() > 0)@if ($r->work->due_on){{ __($r->work->isLate() ? 'press_outside.late' : 'press_outside.due', ['date' => Display::date($r->work->due_on)]) }}@else{{ __('press_outside.states.out') }}@endif @else{{ __('press_outside.states.'.($r->open() > 0 ? $r->work->state : 'back')) }}@endif</span></a></li>@endforeach</ul>@endif
        @if ($outsideCost !== 0)<p class="mt-2 flex justify-between gap-3 border-t border-gray-100 pt-2 text-sm"><span>{{ __('press_outside.job_cost') }}</span><span class="font-semibold tabular-nums">{{ Money::signed($outsideCost) }}</span></p>@endif
        @if ($gives)<p class="mt-3"><a href="{{ route('panel.press_outside.create', ['job' => $job->getKey()]) }}" class="btn-secondary">{{ __('press_outside.give') }}</a></p>@endif
    </section>
@endif
