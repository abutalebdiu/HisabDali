{{-- M75.03 One place of a tutor in a month: how many, a small calendar, a list, paper and the text for the guardian. Written by hand (batch 44). Needs what TutorDayController::of() gives. --}}
@php
    use App\Modules\EduBatches\Support\Lessons; use App\Support\Display; use Carbon\CarbonImmutable; $t = fn (string $k, array $v = []) => __('edu_days.tutor.'.$k, $v);
    $mark = fn ($list) => $list->map(fn ($l) => $l->session === null ? ($l->off ? '' : $t('marks.planned')) : ($l->session->isHeld() ? $t('marks.'.($l->planned ? 'held' : 'extra')) : $t('marks.missed')))->implode(' ');
@endphp
<x-layouts.panel :title="$t('month_title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.tutor_days.index') }}" class="btn-link !px-0">← {{ $t('title') }}</a></p>
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $t('month_title') }}</h1>
    @if ($place === null && $places->isEmpty() && $month === substr($today, 0, 7))<p class="card max-w-2xl text-gray-600">{{ $t('no_places') }}</p>
    @else
        <form method="GET" action="{{ route('panel.tutor_days.month') }}" class="mb-4 flex max-w-2xl flex-wrap items-end gap-3">
            <div class="min-w-40 flex-1"><label for="group" class="label">{{ $t('place') }}</label><select id="group" name="group" class="input">@foreach ($place === null || $places->contains($place) ? $places : $places->prepend($place) as $p)<option value="{{ $p->group_id }}" @selected($place?->is($p))>{{ $p->name() }}</option>@endforeach</select></div>
            <div><label for="month" class="label">{{ __('edu_days.sheet.month') }}</label><input type="month" id="month" name="month" value="{{ $month }}" max="{{ substr($today, 0, 7) }}" class="input"></div>
            <button type="submit" class="btn-secondary">{{ __('edu_days.buttons.show') }}</button></form>
    @endif
    @if ($place !== null)
        <div class="max-w-2xl space-y-4">
            <section class="card"><h2 class="font-semibold">{{ $place->name() }}, {{ $month_words }}</h2><dl class="mt-1 text-sm">@include('edu_days::partials.tutor_count')</dl></section>
            <section class="card">
                <div class="grid grid-cols-7 gap-1 text-center text-sm">@foreach (['sat', 'sun', 'mon', 'tue', 'wed', 'thu', 'fri'] as $w)<span class="text-xs text-gray-500">{{ __('coaching_batches.weekdays.'.$w) }}</span>@endforeach
                    @for ($i = 0, $n = (CarbonImmutable::parse(array_key_first($days))->dayOfWeek + 1) % 7; $i < $n; $i++)<span></span>@endfor
                    @foreach ($days as $on => $list)@php $held = $list->contains(fn ($l) => $l->session?->isHeld()); @endphp<span @class(['rounded-lg border px-1 py-1.5', 'border-emerald-300 bg-emerald-50' => $held, 'border-gray-100' => ! $held])><span class="block">{{ Display::number(CarbonImmutable::parse($on)->day) }}</span><span class="block min-h-5 font-medium" >{{ $mark($list) }}</span></span>@endforeach</div>
                <p class="mt-2 text-xs text-gray-600">@foreach (['held', 'missed', 'extra', 'planned'] as $k){{ $t('marks.'.$k) }} {{ $t('legend.'.$k) }}{{ $loop->last ? '' : ', ' }}@endforeach</p></section>
            <section class="card overflow-x-auto text-sm">@include('edu_days::partials.tutor_month', ['table' => 'w-full [&_td]:border-t [&_td]:border-gray-100 [&_td]:py-2 [&_td]:pr-3'])
                <p class="mt-3"><a href="{{ route('panel.tutor_days.month.print', ['group' => $place->group_id, 'month' => $month]) }}" class="btn-secondary">{{ __('edu_days.buttons.print') }}</a></p></section>
            <section class="card" data-copy-days><label for="message" class="font-semibold">{{ $t('copy_title') }}</label><p class="text-sm text-gray-600">{{ $t('copy_help') }}</p>
                <textarea id="message" rows="4" readonly class="input mt-2">{{ $text }}</textarea><button type="button" class="btn-secondary mt-2 hidden" data-done="{{ $t('copied') }}">{{ $t('copy') }}</button></section>
        </div>
        <script>
            (() => {
                const box = document.querySelector('[data-copy-days]'), button = box?.querySelector('button');
                if (!button || !navigator.clipboard) return;
                button.classList.remove('hidden');
                button.addEventListener('click', () => navigator.clipboard.writeText(box.querySelector('textarea').value).then(() => { button.textContent = button.dataset.done; }));
            })();
        </script>
    @endif
</x-layouts.panel>
