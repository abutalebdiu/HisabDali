{{--
    M81.06, M81.07 The job on the provider's page of a booking: one big button for the next step, then the price of the work, then the ways out.
    Needs $booking, $ask, $mine; draws nothing when the job is not with this business. Never shows a code. Added by hand (batch 23).
--}}
@php
    use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceJobs\Support\JobCodes; use App\Modules\ServiceJobs\Support\JobPage; use App\Modules\ServiceJobs\Support\Jobs; use App\Support\Display;
    $job = in_array($ask->result, ['confirmed', 'done'], true) ? JobPage::provider($booking) : null;
    $list = fn (string $of, array $keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => __('service_job.'.$of.'.'.$k)]);
    $big = 'btn-primary h-14 w-full text-lg sm:w-auto sm:px-10';
@endphp
@if ($job !== null)
    <section class="card" id="job">
        <h2 class="font-semibold">{{ __('service_job.panel.title') }}</h2>
        @if ($booking->started_at)<p class="mt-1 text-sm text-gray-600">{{ __('service_job.panel.started_at', ['time' => W::time($booking->started_at)]) }}@if ($booking->done_at) · {{ __('service_job.panel.done_at', ['time' => W::time($booking->done_at)]) }}@endif</p>@endif

        @allowed('commerce.service.job.work')
            @if ($booking->state === 'confirmed')
                @if (Jobs::mayDepart($booking))
                    <form method="POST" action="{{ route('panel.service_work.depart', $booking->number) }}" class="mt-3">
                        @csrf
                        <button type="submit" class="{{ $big }}">{{ __('service_job.panel.depart') }}</button>
                        <p class="mt-2 text-sm text-gray-600">{{ __('service_job.panel.depart_note') }}</p>
                    </form>
                @else
                    <p class="mt-2 text-sm text-gray-600">{{ __('service_job.panel.depart_from', ['time' => W::time(Jobs::departsFrom($booking))]) }}</p>
                @endif
            @endif

            @if (Jobs::mayStart($booking) || $booking->state === 'started')
                @php $finish = $job['kind'] === 'finish'; $step = $finish ? 'finish' : 'start'; $press = $finish && $job['result'] === 'visit_only' ? 'finish_visit' : $step; $to = route('panel.service_work.'.$step, $booking->number); @endphp
                @if ($finish)
                    @if ($job['waiting'] !== null)<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('service_job.panel.preview_waits') }}</p>@endif
                    @include('service_jobs::partials.preview', ['preview' => $job['preview'], 'title' => __('service_job.panel.preview'), 'none' => __('service_job.panel.preview_none')])
                    @if ($job['result'] === 'visit_only')<p class="mt-2 text-sm text-gray-600">{{ __('service_job.panel.preview_visit') }}</p>@endif
                @endif
                @if (! $job['needed'])
                    <form method="POST" action="{{ $to }}" class="mt-3">
                        @csrf
                        <button type="submit" class="{{ $big }}">{{ __('service_job.panel.'.$press) }}</button>
                        <p class="mt-2 text-sm text-gray-600">{{ __('service_job.panel.'.$step.'_plain') }}</p>
                    </form>
                @else
                    @if ($job['locked'])
                        <p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-900" role="alert">{{ __('service_job.panel.locked') }}</p>
                    @endif
                    <form method="POST" action="{{ $to }}" class="mt-3 space-y-3" novalidate>
                        @csrf
                        <p class="text-sm text-gray-600">{{ __('service_job.panel.'.$step.'_note') }}</p>
                        <div class="max-w-xs"><x-form.text name="code" :label="__('service_job.panel.code')" inputmode="numeric" autocomplete="off" maxlength="4" class="h-14 text-center text-2xl tracking-[0.3em]" /></div>
                        <button type="submit" class="{{ $big }}">{{ __('service_job.panel.'.$press) }}</button>
                    </form>
                    <details class="mt-4" @if ($errors->hasAny(['why', 'words'])) open @endif>
                        <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('service_job.panel.no_code') }}</summary>
                        <form method="POST" action="{{ $to }}" class="mt-2 max-w-sm space-y-3" novalidate>
                            @csrf
                            <p class="text-sm text-gray-600">{{ __('service_job.panel.no_code_note') }}</p>
                            <x-form.select name="why" id="job_why" :label="__('service_job.panel.why')" required :options="$list('without', JobCodes::WITHOUT)" />
                            <x-form.text name="words" id="job_words" :label="__('service_job.panel.words')" :help="__('service_job.panel.words_help')" maxlength="200" />
                            <button type="submit" class="btn-secondary h-12">{{ __('service_job.panel.'.$step.'_without') }}</button>
                        </form>
                    </details>
                @endif
            @endif

            @if (Jobs::maySayAbsent($booking))
                <details class="mt-3" @if ($errors->has('absent')) open @endif>
                    <summary class="btn-link !px-0 cursor-pointer text-sm">{{ __('service_job.panel.absent') }}</summary>
                    <form method="POST" action="{{ route('panel.service_work.absent', $booking->number) }}" class="mt-2 max-w-sm space-y-3" novalidate>
                        @csrf
                        <p class="text-sm text-gray-600">{{ __('service_job.panel.absent_note') }}</p>
                        <x-form.select name="absent" :label="__('service_job.panel.why')" required :options="$list('absent', Jobs::ABSENT)" />
                        <button type="submit" class="btn-danger h-12">{{ __('service_job.panel.absent') }}</button>
                    </form>
                </details>
            @endif
        @endallowed
    </section>

    @foreach ($job['quotes']->reverse() as $quote)
        <section class="card" @if ($quote->state === 'sent') id="quote" @endif>
            <h2 class="flex flex-wrap items-center gap-2 font-semibold">{{ __('service_job.quote.no_label', ['no' => Display::number($quote->no)]) }} <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-800' => $quote->state === 'approved', 'bg-amber-100 text-amber-900' => $quote->state === 'sent', 'bg-gray-100 text-gray-700' => ! in_array($quote->state, ['approved', 'sent'], true)])>{{ __('service_job.quote.states.'.$quote->state) }}</span></h2>
            @include('service_jobs::partials.quote_lines')
            @if ($quote->answer_note)<p class="mt-2 break-words text-sm text-gray-800">{{ __('service_job.quote.said', ['text' => $quote->answer_note]) }}</p>@endif
            @if ($quote->state === 'sent')
                @allowed('commerce.service.job.work')
                    <form method="POST" action="{{ route('panel.service_work.quote_back', [$booking->number, $quote->getKey()]) }}" class="mt-3 space-y-2">
                        @csrf
                        <p class="text-sm text-gray-600">{{ __('service_job.form.waits') }} <a href="{{ route('panel.service_bookings.show', $booking->number) }}" class="btn-link !px-0">{{ __('service_job.track.reload') }}</a></p>
                        <button type="submit" class="btn-secondary h-12">{{ __('service_job.form.take_back') }}</button>
                    </form>
                @endallowed
            @endif
        </section>
    @endforeach

    @if ($booking->state === 'started' && $job['waiting'] === null)
        @allowed('commerce.service.job.work')@include('service_jobs::partials.quote_form')@endallowed
    @endif
@endif
