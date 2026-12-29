{{-- M73.01 A class goes up at the end of a year: choose the class, look, do. Needs $from (null = choose, then $classes); $year, $plan, $next, $groups, $given, $look. Added by hand (batch 43). --}}
@php use App\Modules\EduStudents\Support\ClassUp; use App\Modules\EduStudents\Support\EduSettings; $u = fn (string $k, array $v = []) => $w('edu_students.up.'.$k, $v); $problems = $from === null ? 0 : count(array_filter(array_column($plan, 'problem'))); @endphp
<x-layouts.panel :title="$u('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $from === null ? $u('title') : $u('of_class', ['class' => $from->spoken(), 'year' => EduSettings::num($year)]) }}</h1>
    <p class="mb-3 max-w-3xl text-sm text-gray-600">{{ $u($from === null ? 'intro' : 'intro_class') }}</p>
    @include('edu_students::partials.nav', ['at' => 'up'])
    @if ($from === null)
        @foreach ($errors->all() as $e)<p class="alert-error mb-3 max-w-3xl" role="alert">{{ $e }}</p>@endforeach
        @if ($classes === [])<p class="card max-w-3xl text-gray-600">{{ $u('none') }}</p>
        @else<ul class="card max-w-3xl divide-y divide-gray-100 !p-0">@foreach (array_reverse($classes) as $c)<li><a href="{{ $to('up', ['from' => $c['group']->getKey(), 'year' => $c['year']]) }}" class="flex items-center justify-between gap-3 px-4 py-3 hover:bg-gray-50"><span><span class="font-medium">{{ $c['group']->label() }}</span> <span class="text-sm text-gray-600">{{ EduSettings::num($c['year']) }}</span></span><span class="shrink-0 text-sm text-gray-600">{{ $w('edu_students.count', ['n' => EduSettings::num($c['n'])]) }}</span></a></li>@endforeach</ul><p class="mt-2 max-w-3xl text-sm text-gray-600">{{ $u('order') }}</p>@endif
    @elseif ($plan === [])<p class="card max-w-3xl text-gray-600">{{ $u('done_all') }} <a href="{{ $to('up') }}" class="btn-link !px-0">{{ $u('others') }}</a></p>
    @else
        <form method="POST" action="{{ $to('up.save') }}" class="max-w-3xl space-y-4" novalidate>@csrf<input type="hidden" name="from" value="{{ $from->getKey() }}"><input type="hidden" name="year" value="{{ $year }}">
            <div class="card grid gap-4 sm:grid-cols-3">
                <div><label class="label" for="to">{{ $w('edu_students.fields.up_to') }}</label><select name="to" id="to" class="input">@foreach ($groups as $id => $name)@if ($id !== (string) $from->getKey())<option value="{{ $id }}" @selected($given['to'] === $id)>{{ $name }}</option>@endif @endforeach<option value="finished" @selected($given['to'] === 'finished')>{{ $u('last_class') }}</option></select>@error('to')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="new_year">{{ $w('edu_students.fields.new_year') }}</label><input type="text" inputmode="numeric" name="new_year" id="new_year" value="{{ $given['new_year'] }}" class="input">@error('new_year')<p class="error" role="alert">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="day">{{ $w('edu_students.fields.from_day') }}</label><input type="date" name="day" id="day" value="{{ $given['day'] }}" max="{{ $today }}" class="input">@error('day')<p class="error" role="alert">{{ $message }}</p>@enderror</div></div>
            @error('form')<p class="alert-error" role="alert">{{ $message }}</p>@enderror
            @if ($problems > 0)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $w('edu_students.errors.up_rolls') }}</p>@endif
            <ul class="card divide-y divide-gray-100 !p-0">@foreach ($plan as $p)@php $id = (string) $p['row']->getKey(); $s = $p['row']->student; @endphp
                <li class="flex flex-wrap items-center gap-2 px-4 py-2"><span class="min-w-40 flex-1"><span class="font-medium">{{ $s->label() }}</span>@if ($p['row']->roll !== null) <span class="text-sm text-gray-600">{{ $w('edu_students.fields.roll') }} {{ EduSettings::num($p['row']->roll) }}</span>@endif @if ($p['problem'])<span class="block text-sm text-amber-800">{{ $u('problems.'.$p['problem']) }}</span>@endif</span>
                    <select name="what[{{ $id }}]" class="input w-40" aria-label="{{ $s->label() }}">@foreach ([ClassUp::UP, ClassUp::STAY, ClassUp::FINISHED, ClassUp::SKIP] as $way)@if ($way !== ClassUp::UP || $next !== null)<option value="{{ $way }}" @selected($p['what'] === $way)>{{ $u('what.'.$way) }}</option>@endif @endforeach</select>
                    <input type="text" inputmode="numeric" name="rolls[{{ $id }}]" value="{{ $p['problem'] === 'roll_bad' ? '' : $p['roll'] }}" class="input w-20" aria-label="{{ $s->label().' '.$w('edu_students.fields.roll_new') }}" placeholder="{{ $w('edu_students.fields.roll') }}"></li>@endforeach</ul>
            <p class="help">{{ $u('rolls') }}</p>
            @include('edu_students::partials.over')
            <div class="flex flex-wrap gap-2">@if ($look && $problems === 0)@php $n = array_count_values(array_column($plan, 'what')); @endphp<p class="w-full text-sm">{{ $u('will', ['up' => EduSettings::num($n['up'] ?? 0), 'stay' => EduSettings::num($n['stay'] ?? 0), 'finished' => EduSettings::num($n['finished'] ?? 0)]) }}</p><button type="submit" name="save" value="1" class="btn-primary">{{ $u('do') }}</button>@endif<button type="submit" @class(['btn-primary' => ! $look || $problems > 0, 'btn-secondary' => $look && $problems === 0])>{{ $u('look') }}</button><a href="{{ $to('up') }}" class="btn-secondary">{{ __('ui.cancel') }}</a></div>
        </form>
    @endif
</x-layouts.panel>
