{{-- M73.01, M74.02 Many students at once: write or paste, look, save. Needs $rows (null before the first look), $text, $given, $key, $groups, $group, $today. Added by hand (batch 43). --}}
@php
    use App\Modules\CommunityPeople\Support\PeopleList; use App\Modules\EduStudents\Support\EduSettings; use App\Modules\EduStudents\Support\ManyStudents; use App\Support\TickBox;
    $m = fn (string $k, array $v = []) => __('edu_students.many.'.$k, $v); $good = $rows === null ? 0 : count(array_filter($rows, fn ($r) => in_array($r['state'], ManyStudents::GOOD, true)));
@endphp
<x-layouts.panel :title="$m('title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ $m('title') }}</h1>
    @include('edu_students::partials.nav', ['at' => 'many'])
    @if ($groups === [])<p class="card max-w-3xl text-gray-600">{{ __('edu_students.no_group.'.$house) }}</p>
    @else
    @if ($rows !== null)
        <section class="card mb-4 max-w-3xl"><p class="text-sm text-gray-700">{{ $m('check', ['class' => $groups[$group] ?? '']) }}</p>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">@foreach ($rows as $row)@php $ok = in_array($row['state'], ManyStudents::GOOD, true); $done = in_array($row['state'], ManyStudents::DONE, true); @endphp
                <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="block font-medium">{{ EduSettings::num($row['line']) }}. {{ $row['name'] !== '' ? $row['name'] : $row['text'] }}@if ($row['roll'] !== null) · {{ __('edu_students.fields.roll') }} {{ EduSettings::num($row['roll']) }}@endif</span><span class="block text-gray-600">{{ implode(' · ', array_filter([$row['guardian'], PeopleList::mobile($row['mobile'])])) }}</span></span>
                    <span @class(['max-w-[50%] text-right', 'text-emerald-800' => $ok, 'text-gray-600' => $done, 'text-amber-800' => ! $ok && ! $done])>{{ $row['state'] === 'other_name' && ! \App\Modules\EduStudents\Support\WhoseMobile::told($row['mobile']) ? $m('other_hidden') : $m('states.'.$row['state'], ['name' => (string) $row['other']]) }}</span></li>@endforeach</ul>
            @if ($good > 0)<form method="POST" action="{{ $to('many.store') }}" class="mt-4 space-y-3">@csrf<input type="hidden" name="form_key" value="{{ $key }}">@foreach (['group', 'year', 'on', 'relation', 'papers', 'sms', 'over'] as $f)@if (filled($given[$f] ?? null))<input type="hidden" name="{{ $f }}" value="{{ $given[$f] }}">@endif @endforeach<textarea name="people" class="hidden" readonly>{{ $text }}</textarea><button type="submit" name="save" value="1" class="btn-primary">{{ $m('save', ['n' => EduSettings::num($good)]) }}</button></form>
            @else<p class="mt-3 text-sm text-amber-800">{{ $m('nothing') }}</p>@endif</section>
    @endif
    <form method="POST" action="{{ $to('many.store') }}" class="card max-w-3xl space-y-4" novalidate>@csrf <input type="hidden" name="form_key" value="{{ $key }}">
        <div class="grid gap-4 sm:grid-cols-2"><x-form.select name="group" :label="__('edu_students.fields.'.($school ? 'group' : 'batch'))" :value="$group" :options="$groups" required />
            @if ($school)<x-form.number name="year" :label="__('edu_students.fields.year')" :value="$given['year'] ?? substr($today, 0, 4)" :decimals="0" />@endif
            <x-form.date name="on" :label="__('edu_students.fields.on')" :value="$given['on'] ?? $today" required />
            <x-form.select name="relation" :label="__('edu_students.fields.relation')" :value="$given['relation'] ?? 'father'" :options="\Illuminate\Support\Arr::only(__('edu_students.relations'), ['father', 'mother', 'guardian'])" required /></div>
        <div><label for="people" class="label">{{ __('edu_students.fields.people') }} <span class="text-red-600">*</span></label>
            <textarea id="people" name="people" rows="10" maxlength="40000" placeholder="{{ $m('example') }}" autocomplete="off" @class(['input', 'input-error' => $errors->has('people')])>{{ $text }}</textarea>
            <p class="help">{{ $m('help', ['n' => EduSettings::num(EduSettings::get('bulk_max'))]) }}</p>@error('people')<p class="error">{{ $message }}</p>@enderror</div>
        <fieldset class="space-y-2 rounded-lg border border-gray-200 p-3"><legend class="px-1 font-semibold">{{ __('edu_students.consent.legend') }}</legend>
            <label class="flex items-start gap-2">{{ TickBox::mark('papers') }}<input type="checkbox" name="papers" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('papers', (bool) ($given['papers'] ?? false)))> <span>{{ $m('papers') }} <a href="{{ $to('consent') }}" target="_blank" rel="noopener" class="btn-link !px-0">{{ __('edu_students.consent.paper_empty') }}</a></span></label>@error('papers')<p class="error" role="alert">{{ $message }}</p>@enderror
            <label class="flex items-start gap-2">{{ TickBox::mark('sms') }}<input type="checkbox" name="sms" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600" @checked(TickBox::on('sms', (bool) ($given['sms'] ?? false)))> <span>{{ $m('sms') }}</span></label></fieldset>
        @include('edu_students::partials.over')
        <button type="submit" @class(['btn-primary' => $good === 0, 'btn-secondary' => $good > 0])>{{ $m($rows === null ? 'look' : 'look_again') }}</button>
    </form>
    @endif
</x-layouts.panel>
