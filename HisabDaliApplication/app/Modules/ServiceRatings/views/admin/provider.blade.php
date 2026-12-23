{{-- M81.12 How one provider stands (/admin/service_ratings/providers/{id}). Needs $provider, $figure, $spread, $recent, $least, $next, $steps, $marks, $low. Added by hand (batch 24). --}}
@php
    use App\Modules\ServiceCatalog\Support\ServiceSettings; use App\Modules\ServiceRatings\Requests\StandingStepRequest; use App\Modules\ServiceRatings\Support\RatingRules; use App\Support\Access\Access; use App\Support\Display;
    $n = fn ($v) => Display::number($v); $may = Access::allows('admin.service_rating.moderate'); $board = Access::allows('admin.service_booking.view'); [$fewest, $most] = (array) RatingRules::get('note'); $mine = old('form') === 'step';
@endphp
<x-layouts.admin :title="$provider->name">
    <a href="{{ route('admin.service_ratings.index', ['status' => 'standing']) }}" class="text-sm text-indigo-700 hover:underline">← {{ __('service_rating.admin.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl font-semibold sm:text-2xl">@allowed('admin.service_provider.view')<a href="{{ route('admin.service_providers.show', $provider->getKey()) }}" class="hover:underline">{{ $provider->name }}</a>@else{{ $provider->name }}@endallowed <span class="font-mono text-sm font-normal text-gray-500">{{ $provider->number }}</span></h1>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="min-w-0 space-y-4 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold">{{ __('service_rating.panel.steps') }}</h2>
                @if ($steps->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('service_rating.admin.no_steps') }}</p>@else
                    <ul class="mt-1 divide-y divide-gray-100">
                        @foreach ($steps as $step)
                            <li @class(['py-3', '-mx-2 rounded-lg bg-amber-50 px-2' => $step->isRunning()])>
                                @include('service_ratings::partials.step')
                                @if ($step->mark?->booking)<p class="text-xs text-gray-500">{{ $step->mark->kindLabel() }} · <span class="font-mono">{{ $step->mark->booking->number }}</span></p>@endif
                                @if ($may && $step->isRunning())@include('service_ratings::partials.note_form', ['form' => 's'.$step->getKey(), 'action' => route('admin.service_ratings.step_end', $step->getKey()), 'title' => __('service_rating.admin.end.'.($step->stops() ? 'stop' : 'training')), 'button' => __('service_rating.admin.end.'.($step->stops() ? 'stop' : 'training')), 'help' => __('service_rating.admin.provider_reads'), 'tone' => 'primary'])@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
            <section class="card scroll-mt-24" id="marks">
                <h2 class="font-semibold">{{ __('service_rating.panel.marks') }}</h2>
                <p class="mt-1 text-sm text-gray-600">{{ __('service_rating.next.now', ['used' => $n($next['used']), 'free' => $n($next['free'])]) }}</p>
                @if ($marks->isEmpty())<p class="mt-2 text-sm text-gray-600">{{ __('service_rating.admin.no_marks') }}</p>@else
                    <ul class="mt-1 divide-y divide-gray-100">@foreach ($marks as $mark)<li class="py-3">@include('service_ratings::partials.mark', ['link' => $board && $mark->booking ? route('admin.service_board.show', $mark->booking->number) : null])@if ($mark->denied_at)<p class="mt-1 text-sm text-gray-700">{{ __('service_rating.marks.denied') }}</p>@endif @if ($may)@include('service_ratings::partials.mark_forms')@endif</li>@endforeach</ul>
                @endif
            </section>
            @if ($low->isNotEmpty())<section class="card"><h2 class="font-semibold">{{ __('service_rating.admin.low') }}</h2><ul class="mt-1 divide-y divide-gray-100">@foreach ($low as $rating)<li class="py-3">@include('service_ratings::partials.item', ['all' => true])<a href="{{ route('admin.service_ratings.show', $rating->getKey()) }}" class="text-sm text-indigo-700 hover:underline">{{ __('service_rating.admin.open') }}</a></li>@endforeach</ul></section>@endif
        </div>
        <aside class="space-y-4">
            <section class="card">@include('service_ratings::partials.spread')
                @if ($recent['avg'] !== null)<p class="mt-3 text-sm text-gray-700">{{ __('service_rating.panel.recent', ['stars' => $n(number_format($recent['avg'], 1)), 'count' => $n($recent['count'])]) }}@if ($least !== null) {{ __('service_rating.admin.least', ['least' => $n(number_format($least, 1))]) }}@endif</p>@endif
            </section>
            @if ($may)
                <form method="POST" action="{{ route('admin.service_ratings.step', $provider->getKey()) }}" class="card space-y-3" novalidate>
                    @csrf
                    <input type="hidden" name="form" value="step">
                    <h2 class="font-semibold">{{ __('service_rating.admin.put') }}</h2>
                    <p class="help">{{ __('service_rating.admin.put_help') }}</p>
                    <fieldset class="space-y-1 text-sm"><legend class="sr-only">{{ __('service_rating.fields.kind') }}</legend>@foreach (StandingStepRequest::KINDS as $kind)<label class="flex items-start gap-2"><input type="radio" name="kind" value="{{ $kind }}" @checked($mine && old('kind') === $kind) class="mt-1 h-4 w-4"> <span>{{ __('service_rating.admin.kinds.'.$kind) }}</span></label>@endforeach @if ($mine)@error('kind')<p class="error">{{ $message }}</p>@enderror @endif</fieldset>
                    <div><label for="step_days" class="label">{{ __('service_rating.fields.days') }}</label><input id="step_days" name="days" inputmode="numeric" class="input" value="{{ $mine ? old('days') : '' }}">@if ($mine)@error('days')<p class="error">{{ $message }}</p>@enderror @endif</div>
                    <div><label for="step_note" class="label">{{ __('service_rating.fields.note') }}</label><textarea id="step_note" name="note" rows="3" minlength="{{ $fewest }}" maxlength="{{ $most }}" class="input" required>{{ $mine ? old('note') : '' }}</textarea>@if ($mine)@error('note')<p class="error">{{ $message }}</p>@enderror @endif</div>
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('service_rating.admin.put_button') }}</button>
                </form>
            @endif
        </aside>
    </div>
</x-layouts.admin>
