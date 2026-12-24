{{-- M49.06 The meeting took place: who came. Needs $meeting, $rows, $long, $called, $least, $law, $people, $today. Added by hand (batch 31). --}}
@php
    use App\Support\Display; use App\Support\TickBox; $m = $meeting; $w = fn (string $k, array $v = []) => __('meetings.'.$k, $v); $f = fn (string $k) => __('meetings.fields.'.$k); $n = fn (?int $v) => Display::number($v);
    $ticked = TickBox::picked('came', $rows->where('came', true)->pluck('id')->all()); $day = $m->day->toDateString();
@endphp
<x-layouts.panel :title="$w('came.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.meetings.show', $m) }}" class="btn-link !px-0">← {{ $m->label() }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $w('came.title') }}</h1>
    <form method="POST" action="{{ route('panel.meetings.came.save', $m) }}" class="max-w-2xl space-y-4" novalidate>@csrf @method('PUT')
        <section class="card grid gap-4 sm:grid-cols-2"><x-form.date name="day" :label="$f('held_day')" :value="$day > $today ? $today : $day" required /><x-form.text type="time" name="hour" :label="$f('hour')" :value="$m->hour" /><x-form.text name="place" :label="$f('place')" :value="$m->place" maxlength="150" /></section>
        <section class="card"><h2 class="font-semibold">{{ $w('came.who') }}</h2>
            @if ($least !== null)<p class="text-sm text-gray-700">{{ $w('quorum.need', ['n' => $n($least), 'of' => $n($called)]) }} {{ $w($law ? 'quorum.by_law' : 'quorum.by_own') }}</p>@endif
            @if ($rows->isEmpty())
                <p class="help">{{ $w($long ? 'came.long' : 'came.no_list', ['n' => $n($called)]) }}</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-2"><x-form.number name="called_count" :decimals="0" :label="$f('called_count')" :value="$m->called_count ?? ($long ? $called : null)" /><x-form.number name="came_count" :decimals="0" :label="$f('came_count')" :value="$m->came_count" /></div>
            @else
                <p class="help">{{ $w('came.help') }}</p>{{ TickBox::mark('came') }}
                <input type="search" data-find hidden class="input mt-2" placeholder="{{ $w('came.find') }}" aria-label="{{ $w('came.find') }}">
                <label class="mt-2 flex items-center gap-3 rounded-lg bg-emerald-50 px-3 py-3 font-medium text-emerald-900"><input type="checkbox" name="all" value="1" class="h-6 w-6 rounded border-gray-300" @checked(old('all'))> {{ $w('came.all') }}</label>
                <p class="mt-2 text-sm text-gray-700" data-count hidden data-words="{{ $w('came.ticked') }}"></p>
                <div class="mt-1 divide-y divide-gray-100" data-list>@foreach ($rows as $r)<label class="flex items-center gap-3 py-3" data-name="{{ mb_strtolower($r['name']) }}"><input type="checkbox" name="came[]" value="{{ $r['id'] }}" class="h-6 w-6 shrink-0 rounded border-gray-300" @checked(in_array($r['id'], $ticked, true))><span><span class="font-medium">{{ $r['name'] }}</span>@if ($r['post'] !== '') <span class="text-sm text-gray-600">{{ $r['post'] }}</span>@endif</span></label>@endforeach</div>
            @endif
            @error('came')<p class="error">{{ $message }}</p>@enderror
        </section>
        <section class="card grid gap-4 sm:grid-cols-2"><x-form.number name="guests" :decimals="0" :label="$f('guests')" :value="$m->guests" /><x-form.text name="guests_words" :label="$f('guests_words')" :value="$m->guests_words" maxlength="200" /></section>
        <section class="card grid gap-4 sm:grid-cols-2">
            @foreach (['chair', 'writer'] as $post)
                @if ($people !== [])<x-form.select :name="$post.'_id'" :label="$f($post.'_id')" :options="$people" :value="$m->{$post.'_id'}" />@endif
                <x-form.text :name="$post.'_words'" :label="$people === [] ? $f($post.'_id') : $f('other_name')" :value="$m->{$post.'_words'}" maxlength="100" />
            @endforeach
        </section>
        <div class="flex gap-2"><button type="submit" class="btn-primary">{{ $w($m->wasHeld() ? 'came.save' : 'came.next') }}</button><a href="{{ route('panel.meetings.show', $m) }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
    </form>
    <script>
        document.addEventListener('DOMContentLoaded', () => { const list = document.querySelector('[data-list]'); if (! list) return;
            const find = document.querySelector('[data-find]'), count = document.querySelector('[data-count]'), all = document.querySelector('input[name="all"]'), rows = [...list.children], bn = document.documentElement.lang === 'bn';
            const show = () => { const n = all.checked ? rows.length : list.querySelectorAll('input:checked').length; count.textContent = count.dataset.words.replace(':n', bn ? String(n).replace(/\d/g, d => '০১২৩৪৫৬৭৮৯'[d]) : n); };
            find.hidden = count.hidden = false; show();
            find.addEventListener('keydown', e => { if (e.key === 'Enter') e.preventDefault(); });
            find.addEventListener('input', () => rows.forEach(r => { r.style.display = r.dataset.name.includes(find.value.trim().toLowerCase()) ? '' : 'none'; }));
            all.addEventListener('change', () => { rows.forEach(r => r.querySelector('input').checked = all.checked); show(); });
            list.addEventListener('change', () => { if (list.querySelectorAll('input:checked').length < rows.length) all.checked = false; show(); }); });
    </script>
</x-layouts.panel>
