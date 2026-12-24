{{-- M49.06 What was said on each point. Needs $meeting. Added by hand (batch 31). --}}
@php use App\Support\Display; $m = $meeting; $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); $f = fn (string $k) => __('meetings.fields.'.$k); @endphp
<x-layouts.panel :title="$w('buttons.minutes')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.meetings.show', $m) }}" class="btn-link !px-0">← {{ $m->label() }}</a></p>
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('buttons.minutes') }}</h1><p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('minutes_help') }}</p>
    <form method="POST" action="{{ route('panel.meetings.minutes.save', $m) }}" class="card max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        @foreach ($m->points as $i => $p)<x-form.textarea :name="'points['.$p->getKey().']'" rows="4" :label="Display::number($i + 1).'. '.$p->title" :value="$p->words" maxlength="3000" />@endforeach
        <details @if ($m->points->isEmpty() || $errors->has('more.*') || $errors->has('agenda')) open @endif><summary class="cursor-pointer text-emerald-800">{{ $w('more_points') }}</summary>
            @error('agenda')<p class="error">{{ $message }}</p>@enderror
            @foreach (range(0, 2) as $i)<div class="mt-3 space-y-3 border-t border-gray-100 pt-3"><x-form.text :name="'more['.$i.'][title]'" :label="$f('point')" maxlength="300" /><x-form.textarea :name="'more['.$i.'][words]'" :label="$f('words_on')" maxlength="3000" /></div>@endforeach</details>
        <div class="flex flex-wrap gap-2"><button type="submit" name="next" value="1" class="btn-primary">{{ $w('save_then_decision') }}</button><button type="submit" class="btn-secondary">{{ __('ui.save') }}</button><a href="{{ route('panel.meetings.show', $m) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
</x-layouts.panel>
