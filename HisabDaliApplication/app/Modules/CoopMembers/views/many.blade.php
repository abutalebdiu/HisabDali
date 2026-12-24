{{-- M49.01 Many members at once: write or paste, look, save. Needs $rows (null before the first look), $text, $since, $key, $mobiles. Added by hand (batch 30). --}}
@php
    use App\Modules\CommunityPeople\Support\CommunitySettings; use App\Modules\CommunityPeople\Support\ManyPeople; use App\Modules\CommunityPeople\Support\PeopleList; use App\Support\Display;
    $m = fn (string $k, array $v = []) => __('community_people.many.'.$k, $v); $good = $rows === null ? 0 : count(array_filter($rows, fn ($r) => in_array($r['state'], ManyPeople::GOOD, true)));
@endphp
<x-layouts.panel :title="$m('title.member')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.coop_members.index') }}" class="btn-link !px-0">← {{ __('community_people.back.member') }}</a></p>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ $m('title.member') }}</h1>
    @if ($rows !== null)
        <section class="card mb-4 max-w-3xl">
            <p class="text-sm text-gray-700">{{ $m('check') }}</p>
            <ul class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach ($rows as $row)
                    @php $ok = in_array($row['state'], ManyPeople::GOOD, true); $done = in_array($row['state'], ManyPeople::DONE, true); @endphp
                    <li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0"><span class="block font-medium">{{ Display::number($row['line']) }}. {{ $row['name'] !== '' ? $row['name'] : $row['text'] }}</span><span class="block text-gray-600">{{ implode(' · ', array_filter([PeopleList::mobile($row['mobile']), $row['village']])) }}</span></span>
                        <span @class(['max-w-[55%] text-right', 'text-emerald-800' => $ok, 'text-gray-600' => $done, 'text-amber-800' => ! $ok && ! $done])>{{ $m('states.'.$row['state']) }}@if ($row['state'] === 'other_name' && $mobiles)<span class="block">{{ $m('known_as', ['name' => $row['other']]) }}</span>@endif</span></li>
                @endforeach
            </ul>
            @if ($good > 0)
                <form method="POST" action="{{ route('panel.coop_members.many.store') }}" class="mt-4">@csrf<input type="hidden" name="form_key" value="{{ $key }}"><input type="hidden" name="since" value="{{ $since }}"><textarea name="people" class="hidden" readonly>{{ $text }}</textarea><button type="submit" name="save" value="1" class="btn-primary">{{ $m('save', ['n' => Display::number($good)]) }}</button></form>
            @else<p class="mt-3 text-sm text-amber-800">{{ $m('nothing') }}</p>@endif
        </section>
    @endif
    <form method="POST" action="{{ route('panel.coop_members.many.store') }}" class="card max-w-3xl space-y-4" novalidate>
        @csrf <input type="hidden" name="form_key" value="{{ $key }}">
        <div><label for="people" class="label">{{ __('community_people.fields.people') }} <span class="text-red-600">*</span></label>
            <textarea id="people" name="people" rows="10" maxlength="40000" placeholder="{{ $m('example') }}" @class(['input', 'input-error' => $errors->has('people')])>{{ $text }}</textarea>
            <p class="help">{{ $m('help', ['n' => Display::number(CommunitySettings::get('bulk_max'))]) }}</p>@error('people')<p class="error">{{ $message }}</p>@enderror</div>
        <x-form.date name="since" :label="__('community_people.fields.since')" :value="$since" />
        <button type="submit" @class(['btn-primary' => $good === 0, 'btn-secondary' => $good > 0])>{{ $m($rows === null ? 'look' : 'look_again') }}</button>
    </form>
</x-layouts.panel>
