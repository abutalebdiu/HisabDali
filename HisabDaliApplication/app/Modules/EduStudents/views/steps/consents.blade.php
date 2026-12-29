{{-- M73.01, M74.02 Consents of one student: what counts now, a yes or a taking back, everything written before. The text is a draft for a lawyer: said here, never on the paper. Needs $student, $now, $rows, $owed, $today. Added by hand (batch 43). --}}
@php use App\Modules\EduStudents\Models\EduConsent; use App\Modules\Ledger\Support\Money; use App\Support\Display; $typed = old('kind'); @endphp
<x-layouts.panel :title="$w('edu_students.consent.title')">
    @include('edu_students::partials.head', ['title' => $w('edu_students.consent.title')])
    <p class="mb-3 max-w-2xl text-sm"><a href="{{ $to('consent', ['student' => $student->getKey()]) }}" class="btn-link !px-0">{{ $w('edu_students.consent.paper') }}</a></p>
    <div class="max-w-2xl space-y-4">
        @if ($student->wiped_at === null)
        @foreach (EduConsent::KINDS as $kind)@php $c = $now[$kind] ?? null; $give = ! $c?->given; $mine = $typed === $kind; @endphp
            <section class="card"><h2 class="font-semibold">{{ $w('edu_students.consent.kinds.'.$kind) }}</h2>
                <p @class(['text-sm', 'text-emerald-800' => $c?->given, 'text-amber-800' => ! $c?->given])>{{ $c === null ? $w('edu_students.consent.never') : $w('edu_students.consent.'.($c->given ? 'yes' : 'no').'_on', ['day' => Display::date($c->day)]).' · '.$w('edu_students.consent.how.'.$c->how) }}</p>
                @includeWhen($house === 'coaching', 'edu_days::partials.consent_again', ['kind' => $kind, 'c' => $c])
                <details class="mt-2" @if ($mine) open @endif><summary class="cursor-pointer text-sm text-gray-700">{{ $w('edu_students.consent.'.($give ? 'give' : 'take_back')) }}</summary>
                    <form method="POST" action="{{ $to('consents.save', $student) }}" class="mt-3 space-y-3" novalidate>@csrf<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="given" value="{{ $give ? 1 : 0 }}">
                        @if ($kind === EduConsent::DATA && ! $give)<ul class="list-disc space-y-1 rounded-lg bg-amber-50 py-2 pl-7 pr-3 text-sm text-amber-900">@foreach ((array) $w('edu_students.consent.follows') as $line)<li>{{ $line }}</li>@endforeach @if ($owed)<li>{{ $w('edu_students.leave.owed', ['sum' => Money::show($owed)]) }}</li>@endif</ul>@endif
                        <div><label class="label" for="how_{{ $kind }}">{{ $w('edu_students.fields.how') }}</label><select name="how" id="how_{{ $kind }}" class="input">@foreach ($give ? EduConsent::HOWS : EduConsent::BACK_HOWS as $how)<option value="{{ $how }}" @selected($mine && old('how') === $how)>{{ $w('edu_students.consent.how.'.$how) }}</option>@endforeach</select>@if ($mine)@error('how')<p class="error">{{ $message }}</p>@enderror @endif</div>
                        <div><label class="label" for="day_{{ $kind }}">{{ $w('edu_students.fields.consent_day') }}</label><input type="date" name="day" id="day_{{ $kind }}" value="{{ $mine && is_string(old('day')) ? old('day') : $today }}" class="input">@if ($mine)@error('day')<p class="error">{{ $message }}</p>@enderror @endif</div>
                        @if ($kind === EduConsent::DATA && ! $give)<label class="flex items-start gap-2"><input type="checkbox" name="sure" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-emerald-600"> <span>{{ $w('edu_students.consent.sure') }}</span></label>@if ($mine)@error('sure')<p class="error" role="alert">{{ $message }}</p>@enderror @endif @endif
                        <button type="submit" class="{{ $give ? 'btn-primary' : 'btn-secondary' }}">{{ $w('edu_students.consent.'.($give ? 'give_do' : 'back_do')) }}</button></form></details></section>@endforeach
        @endif
        <section class="card"><h2 class="font-semibold">{{ $w('edu_students.consent.log') }}</h2>
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($rows as $r)<li class="py-1.5"><span class="font-medium">{{ $w('edu_students.consent.kinds.'.$r->kind) }}: {{ $w('edu_students.consent.'.($r->given ? 'yes' : 'no')) }}</span> · {{ Display::date($r->day) }} · {{ $w('edu_students.consent.how.'.$r->how) }}<span class="block text-gray-600">{{ implode(' · ', array_filter([$r->party?->name, $w('edu_students.consent.version', ['v' => Display::digits($r->version)]), $r->writer?->name])) }}</span></li>@endforeach</ul></section>
        <p class="text-sm text-gray-600">{{ $w('edu_students.consent.draft') }}</p>
    </div>
</x-layouts.panel>
