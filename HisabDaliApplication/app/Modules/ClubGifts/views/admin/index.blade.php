{{-- M51.02 /admin/club_foreign: the switch for money from abroad with the legal opinion behind it. No donor and no sum. Needs what ClubForeignCheckController::index gives. Added by hand (batch 31). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('club_foreign.admin.'.$k, $v); $f = fn (string $k) => __('club_foreign.fields.'.$k); $today = \App\Modules\ClubPeople\Support\ClubSettings::today(); $check_open = $check !== null; @endphp
<x-layouts.admin :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-2 max-w-3xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <section class="mb-4 max-w-3xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900"><p class="font-medium">{{ __('club_foreign.rules.title') }}</p><ul class="mt-1 list-disc space-y-1 pl-5">@foreach ((array) __('club_foreign.rules.lines') as $line)<li>{{ $line }}</li>@endforeach</ul><p class="mt-1">{{ __('club_foreign.rules.source') }}</p></section>
    <section class="card mb-6 max-w-3xl text-sm"><h2 class="mb-2 text-base font-semibold">{{ $w('switch') }} <span @class(['ml-1 inline-block rounded-full px-2 py-0.5 text-xs font-normal', 'bg-emerald-50 text-emerald-800' => $check_open, 'bg-gray-100 text-gray-700' => ! $check_open])>{{ $w($check_open ? 'open' : 'shut') }}</span></h2>
        @if ($check_open)@include('club_gifts::admin.check', ['row' => $check])@else<p class="text-gray-700">{{ $w('none') }}</p>@endif
        <p class="mt-2 text-gray-700">{{ $w('clubs', ['n' => Display::number($clubs), 'm' => Display::number($registered)]) }}</p>
        @if ($may)
            <details class="mt-3 border-t border-gray-100 pt-3" @if ($errors->hasAny(['given_by', 'number', 'issued_on', 'words', 'check'])) open @endif><summary class="cursor-pointer font-medium text-indigo-700">{{ $w($check_open ? 'form_new' : 'form') }}</summary>
                <form method="POST" action="{{ route('admin.club_foreign.open') }}" class="mt-3 space-y-3" novalidate>@csrf @error('check')<p class="error" role="alert">{{ $message }}</p>@enderror
                    <x-form.text name="given_by" :label="$f('given_by')" maxlength="150" required />
                    <div class="grid gap-3 sm:grid-cols-2"><x-form.text name="number" :label="$f('number')" maxlength="80" required /><x-form.date name="issued_on" :label="$f('issued_on')" :max="$today" required /></div>
                    <x-form.textarea name="words" :label="$f('words')" :help="$w('words_help')" maxlength="2000" rows="4" required />
                    <button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ $w('button') }}</button></form></details>
            @if ($check_open)<details class="mt-3 border-t border-gray-100 pt-3" @error('reason') open @enderror><summary class="cursor-pointer text-red-700">{{ $w('shut_title') }}</summary>
                <form method="POST" action="{{ route('admin.club_foreign.shut', $check) }}" class="mt-3 space-y-3" novalidate>@csrf<p class="text-gray-700">{{ $w('shut_help') }}</p><x-form.text name="reason" :label="$f('reason')" maxlength="500" required /><button type="submit" class="btn-danger">{{ $w('shut_button') }}</button></form></details>@endif
        @endif
        @if ($past->isNotEmpty())<details class="mt-3 border-t border-gray-100 pt-3"><summary class="cursor-pointer">{{ $w('past') }}</summary><ul class="mt-2 divide-y divide-gray-100">@foreach ($past as $row)<li class="py-2">@include('club_gifts::admin.check')</li>@endforeach</ul></details>@endif
    </section>
</x-layouts.admin>
