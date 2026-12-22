{{-- M26.05 The review area by area: what the server saw and what a person looked at. Needs $review and $write (may points be saved). Added by hand (batch 18). --}}
@php
    use App\Modules\LaunchReview\Support\LaunchChecks; use App\Support\Display;
    $seen = collect((array) $review->checks)->groupBy('area');
    $points = $review->points->keyBy('point');
    $time = fn ($at) => Display::digits($at->copy()->timezone('Asia/Dhaka')->format('d-m-Y H:i'));
@endphp
<div class="grid gap-4 lg:grid-cols-2">
    @foreach (LaunchChecks::POINTS as $area => $keys)
        <section class="card h-fit text-sm">
            <h2 class="text-base font-semibold">{{ __('launch_review.areas.'.$area) }}</h2>
            <h3 class="mt-3 text-xs font-medium text-gray-500">{{ __('launch_review.server_sees') }}</h3>
            <ul class="divide-y divide-gray-100">
                @forelse ($seen[$area] ?? [] as $c)
                    <li class="py-2">
                        <p class="flex flex-wrap items-center gap-2">
                            @if ($c['ok'])<span class="rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-800 ring-1 ring-inset ring-emerald-200">{{ __('launch_review.right') }}</span>@else @include('launch_review::admin._severity', ['severity' => $c['severity']]) @endif
                            <span class="font-medium text-gray-900">{{ LaunchChecks::words($c, 'title') }}</span>
                        </p>
                        @unless ($c['ok'])
                            <p class="mt-1 break-words text-gray-700">{{ LaunchChecks::words($c, 'bad') }}</p>
                            <p class="mt-1 break-words text-gray-600">{{ __('launch_review.how') }} {{ LaunchChecks::words($c, 'fix') }}</p>
                        @endunless
                    </li>
                @empty
                    <li class="py-2 text-gray-500">{{ __('launch_review.never') }}</li>
                @endforelse
            </ul>
            <h3 class="mt-3 text-xs font-medium text-gray-500">{{ __('launch_review.people_look') }}</h3>
            @foreach ($keys as $key)
                @php $p = $points[$key] ?? null; $mine = old('point') === $key; @endphp
                <div id="point-{{ $key }}" class="border-t border-gray-100 py-2 first:border-0">
                    <p class="font-medium text-gray-900">{{ __('launch_review.points.'.$key.'.title') }}</p>
                    <p class="text-gray-600">{{ __('launch_review.points.'.$key.'.what') }}</p>
                    <p @class(['mt-1', 'text-emerald-800' => $p?->ok, 'text-red-800' => $p && ! $p->ok, 'text-gray-500' => ! $p])>{{ $p ? __('launch_review.'.($p->ok ? 'right' : 'not_right')) : __('launch_review.not_looked') }}@if ($p): <span class="break-words text-gray-700">{{ $p->note }}</span>@endif</p>
                    @if ($p)<p class="text-xs text-gray-500">{{ $p->user?->name ?? '—' }}, {{ $time($p->seen_at) }}</p>@endif
                    @if ($write)
                        <details class="mt-1" @if ($mine) open @endif>
                            <summary class="cursor-pointer text-xs text-indigo-700">{{ __('ui.edit') }}</summary>
                            <form method="POST" action="{{ route('admin.launch_review.point') }}" class="mt-2 space-y-3" novalidate>
                                @csrf
                                <input type="hidden" name="point" value="{{ $key }}">
                                <fieldset class="flex flex-wrap gap-4">
                                    <legend class="sr-only">{{ __('launch_review.fields.ok') }}</legend>
                                    @foreach (['1' => 'right', '0' => 'not_right'] as $value => $word)
                                        <label class="inline-flex items-center gap-2"><input type="radio" name="ok" value="{{ $value }}" @checked($mine ? (string) old('ok') === (string) $value : ($p !== null && (string) (int) $p->ok === (string) $value))> {{ __('launch_review.'.$word) }}</label>
                                    @endforeach
                                </fieldset>
                                @if ($mine) @error('ok')<p class="error">{{ $message }}</p>@enderror @endif
                                <label class="label" for="note_{{ $key }}">{{ __('launch_review.fields.note') }}</label>
                                <textarea id="note_{{ $key }}" name="note" rows="2" maxlength="500" class="input" required>{{ $mine ? old('note') : $p?->note }}</textarea>
                                @if ($mine) @error('note')<p class="error">{{ $message }}</p>@enderror @endif
                                <button type="submit" class="btn-secondary">{{ __('launch_review.save_point') }}</button>
                            </form>
                        </details>
                    @endif
                </div>
            @endforeach
        </section>
    @endforeach
</div>
