{{-- M84.02 One job for the mechanic: problems, lines with "done", the next step. No price, no name or mobile of the customer. Needs $job, $lines, $hands, $asks. Added by hand (batch 47). --}}
@php use App\Support\Display; $working = $job->working(); @endphp
<x-layouts.panel :title="__('garage_jobs.one', ['n' => $job->number()])">
    <a href="{{ route('panel.garage_work.index') }}" class="btn-link !px-0">← {{ __('garage_jobs.work.title') }}</a>
    <div class="mb-4 flex max-w-3xl flex-wrap items-start justify-between gap-3"><div><h1 class="text-xl font-semibold sm:text-2xl">{{ $job->number() }} · {{ $job->vehicle?->label() }}</h1><p class="text-gray-700">{{ $job->vehicle?->about() }}@if ($job->km !== null) · {{ __('garage_jobs.slip.km_value', ['km' => Display::number($job->km)]) }}@endif</p>
        <p @class(['text-sm', 'font-medium text-rose-700' => $job->isLate(), 'text-gray-600' => ! $job->isLate()])>{{ $job->promised_on ? __('garage_jobs.promised', ['day' => Display::date($job->promised_on)]) : __('garage_jobs.no_promise') }}</p></div>@include('garage_jobs::partials.state')</div>
    <div class="max-w-3xl space-y-4">
        @if ($job->isOpen())<section class="card">@error('form')<p class="error">{{ $message }}</p>@enderror @include('garage_jobs::partials.next', ['office' => false])</section>@endif
        @if ($job->problems->isNotEmpty())<section class="card"><h2 class="font-semibold">{{ __('garage_jobs.show.problems') }}</h2>@error('reason')<p class="error">{{ $message }}</p>@enderror<div class="divide-y divide-gray-100">@foreach ($job->problems as $problem)@include('garage_jobs::partials.problem', ['may' => $working])@endforeach</div></section>@endif
        @if ($lines->isNotEmpty())<section class="card"><h2 class="font-semibold">{{ __('garage_jobs.lines.title') }}</h2>@if ($working)@include('garage_jobs::partials.work_lines')@else<ul class="mt-2 divide-y divide-gray-100">@foreach ($lines as $line)<li class="py-2">{{ $line->name }}@if ($line->qtyText() !== '') × {{ $line->qtyText() }}@endif</li>@endforeach</ul>@endif</section>@endif
        @if ($job->note || $job->inside || $job->marks)<section class="card text-sm">@if ($job->note)<p class="whitespace-pre-line">{{ $job->note }}</p>@endif @if ($job->inside)<p>{{ __('garage_jobs.show.inside') }}: {{ $job->inside }}</p>@endif @if ($job->marks)<p>{{ __('garage_jobs.show.marks') }}: {{ $job->marks }}</p>@endif</section>@endif
    </div>
</x-layouts.panel>
