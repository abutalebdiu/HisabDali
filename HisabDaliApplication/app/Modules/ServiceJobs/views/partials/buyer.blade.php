{{--
    M81.06, M81.07 The job on the buyer's page of a booking: the price that waits for an answer, the code of the next step, the line of steps,
    "nobody came". Needs $booking; loads the rest itself (Support\JobPage) and draws nothing when there is nothing to say. Added by hand (batch 23).
--}}
@php
    use App\Modules\Ledger\Support\Money; use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceJobs\Support\JobPage; use App\Support\Display;
    $job = JobPage::buyer($booking);
    $card = 'mt-5 rounded-2xl border bg-white p-5 shadow-sm';
@endphp
@if ($job !== null)
    @if (($quote = $job['waiting']) !== null)
        @php $after = $job['after']; $show = fn (int $p) => Money::show($p); @endphp
        <section class="{{ $card }} border-amber-400 ring-1 ring-amber-400" id="quote" aria-labelledby="quote-title">
            <h2 id="quote-title" class="text-lg font-bold text-gray-900">{{ __('service_job.quote.title') }}</h2>
            <p class="mt-1 text-sm text-gray-700">{{ __('service_job.quote.intro', ['provider' => $booking->provider_name]) }}</p>
            @include('service_jobs::partials.quote_lines', ['quote' => $quote])
            <div class="mt-3 space-y-1 text-sm text-gray-900">
                @if ($after['visit_off'] > 0)<p>{{ __('service_job.quote.visit_off', ['amount' => $show($after['visit_off'])]) }}</p>@endif
                @if ($after['total'] === $quote->total_paisa)
                    <p class="font-medium">{{ __('service_job.quote.all_in') }}</p>
                @else
                    <p class="font-medium">{{ __('service_job.quote.after', ['amount' => $show($after['total'])]) }}</p>
                    @foreach (['visit', 'base', 'fee'] as $part)@if ($after[$part] > 0)<p>{{ __('service_job.quote.after_'.$part, ['amount' => $show($after[$part])]) }}</p>@endif @endforeach
                    @if ($after['less'] > 0)<p>{{ __('service_bill.quote_less', ['amount' => $show($after['less'])]) }}</p>@endif
                @endif
                @if ($booking->price_type === 'visit_quote' && $after['base'] === 0)<p class="text-gray-600">{{ $after['no'] > 0 ? __('service_job.quote.visit_only', ['amount' => $show($after['no'])]) : __('service_job.quote.visit_free') }}</p>@endif
            </div>
            @if (\App\Modules\ServiceOffices\Support\OfficeRequests::mayQuote($booking, $quote, auth()->user()))
            <form method="POST" action="{{ route('services.job.quote_yes', [$booking->number, $quote->getKey()]) }}" class="mt-4">
                @csrf
                <button type="submit" class="inline-flex h-14 w-full items-center justify-center rounded-xl bg-teal-600 px-6 text-lg font-semibold text-white hover:bg-teal-700">{{ __('service_job.quote.yes') }}</button>
            </form>
            @else
                {{-- M81.16 (batch 48): above the sum of the office somebody else says yes. --}}
                <p class="mt-4 rounded-xl bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('service_offices.errors.quote_approval') }}</p>
            @endif
            <details class="mt-3" @if ($errors->has('why')) open @endif>
                <summary class="flex h-12 cursor-pointer items-center justify-center rounded-xl border border-gray-300 px-6 font-semibold text-gray-800 hover:bg-gray-50">{{ __('service_job.quote.no') }}</summary>
                <form method="POST" action="{{ route('services.job.quote_no', [$booking->number, $quote->getKey()]) }}" class="mt-3 space-y-3" novalidate>
                    @csrf
                    <x-form.text name="why" id="quote_why" :label="__('service_job.quote.why')" :help="__('service_job.quote.why_help')" maxlength="200" />
                    <button type="submit" class="btn-danger h-12">{{ __('service_job.quote.no') }}</button>
                </form>
            </details>
        </section>
    @endif

    @if ($job['code'] !== null)
        @php $kind = $job['kind']; @endphp
        <section class="{{ $card }} border-teal-500" id="code" aria-labelledby="code-title">
            <h2 id="code-title" class="font-semibold text-gray-900">{{ __('service_job.buyer.'.$kind.'_title') }}</h2>
            @if ($job['locked'])
                <p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-900" role="alert">{{ __('service_job.buyer.locked') }}</p>
            @else
                <p class="mt-1 font-mono text-4xl font-bold tracking-[0.3em] text-teal-800">{{ Display::digits($job['code']) }}</p>
                <p class="mt-2 text-sm font-medium text-gray-900">{{ __('service_job.buyer.'.($kind === 'finish' && $job['waiting'] !== null ? 'finish_waits' : $kind.'_note'), ['provider' => $booking->provider_name]) }}</p>
            @endif
            @if ($job['preview'] !== null)@include('service_jobs::partials.preview', ['preview' => $job['preview'], 'title' => __('service_job.buyer.bill_now'), 'none' => __('service_job.buyer.bill_none')])@endif
            <form method="POST" action="{{ route('services.job.code', [$booking->number, $kind]) }}" class="mt-3 flex flex-wrap items-center gap-3">
                @csrf
                <button type="submit" class="inline-flex h-10 items-center rounded-xl border border-teal-600 px-4 text-sm font-semibold text-teal-700 hover:bg-teal-50">{{ __('service_job.buyer.new_code') }}</button>
                <span class="text-xs text-gray-500">{{ __('service_job.buyer.new_code_note') }}</span>
            </form>
        </section>
    @elseif ($job['preview'] !== null)
        <section class="{{ $card }} border-gray-200">@include('service_jobs::partials.preview', ['preview' => $job['preview'], 'title' => __('service_job.buyer.bill_now'), 'none' => __('service_job.buyer.bill_none')])</section>
    @endif

    <section class="{{ $card }} border-gray-200" id="track" aria-labelledby="track-title">
        <h2 id="track-title" class="flex flex-wrap items-center justify-between gap-2 font-semibold text-gray-900">{{ __('service_job.track.title') }} @if ($booking->isGoingOn())<a href="{{ route('services.booking', $booking->number) }}" class="text-sm font-medium text-teal-700 hover:underline">{{ __('service_job.track.reload') }}</a>@endif</h2>
        <ol class="mt-3 text-sm">
            @foreach ($job['track'] as $step)
                <li class="relative flex gap-3 pb-4 last:pb-0" @if ($step['now']) aria-current="step" @endif>
                    @unless ($loop->last)<span @class(['absolute left-[0.6rem] top-5 h-full w-0.5', 'bg-teal-500' => $step['done'], 'bg-gray-200' => ! $step['done']]) aria-hidden="true"></span>@endunless
                    <span @class(['relative mt-0.5 h-5 w-5 shrink-0 rounded-full border-2', 'border-teal-600 bg-teal-600' => $step['done'], 'border-gray-300 bg-white' => ! $step['done'], 'ring-4 ring-teal-100' => $step['now']]) aria-hidden="true"></span>
                    <span class="min-w-0 flex-1">
                        <span @class(['font-medium', 'text-gray-900' => $step['done'], 'text-gray-500' => ! $step['done']])>{{ __('service_job.track.steps.'.$step['key']) }}</span>@if ($step['now']) <span class="rounded bg-teal-50 px-1.5 py-0.5 text-xs font-medium text-teal-800">{{ __('service_job.track.now') }}</span>@endif
                        @if ($step['at'] !== null && ($step['done'] || $step['key'] === 'quote'))<span class="block text-xs text-gray-500">{{ W::time($step['at']) }}</span>@endif
                        @if ($step['note'] !== null)<span class="block text-xs text-gray-700">{{ $step['note'] }}</span>@endif
                    </span>
                </li>
            @endforeach
        </ol>
        @if ($job['earlier']->isNotEmpty())
            <details class="mt-4 border-t border-gray-100 pt-3">
                <summary class="cursor-pointer text-sm font-medium text-teal-700">{{ __('service_job.quote.earlier') }}</summary>
                @foreach ($job['earlier'] as $old)
                    <h3 class="mt-3 text-sm font-semibold text-gray-900">{{ __('service_job.quote.no_label', ['no' => Display::number($old->no)]) }} · {{ __('service_job.track.quotes.'.$old->state) }}</h3>
                    @include('service_jobs::partials.quote_lines', ['quote' => $old])
                @endforeach
            </details>
        @endif
    </section>

    @if ($job['no_show'])
        <details class="{{ $card }} border-gray-200" id="no-show">
            <summary class="cursor-pointer font-medium text-red-700">{{ __('service_job.buyer.no_show') }}</summary>
            <p class="mt-2 text-sm text-gray-600">{{ __('service_job.buyer.no_show_note') }}</p>
            <form method="POST" action="{{ route('services.job.no_show', $booking->number) }}" class="mt-3">
                @csrf
                <button type="submit" class="btn-danger h-12">{{ __('service_job.buyer.no_show_sure') }}</button>
            </form>
        </details>
    @endif
@endif
