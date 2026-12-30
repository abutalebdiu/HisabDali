{{--
    M26.04 The calm page before the account and the panel (/account/before): new terms or privacy
    to agree to with what changed (MSG-M26.04-03, MSG-M24.04-19), the question about the age for
    somebody nobody asked, and the guardian's code for somebody under 18. Nothing is ticked
    beforehand; the texts, a copy of the data, deletion and logging out stay open.
    Written by hand (batch 49): a process, not a list.
--}}
@php
    use App\Modules\Privacy\Support\Age;
    use App\Support\Display;
@endphp

<x-layouts.site :title="__('consents.ask.title')">
    <section class="mx-auto max-w-2xl px-4 py-10">
        <h1 class="text-2xl font-bold text-gray-900">{{ __('consents.ask.title') }}</h1>
        <p class="mt-2 text-gray-600">{{ __($needs['guardian'] ? 'consents.ask.intro_guardian' : 'consents.ask.intro') }}</p>
        @include('account_security::partials.flash')

        <form method="POST" action="{{ route('account.ask.store') }}" class="mt-6 space-y-5" novalidate>
            @csrf
            {{-- Enter in any field means "go on", not "send a code" again. --}}
            <button type="submit" class="hidden" tabindex="-1" aria-hidden="true"></button>
            <input type="hidden" name="seen" value="{{ $seen }}">

            @foreach ($docs as $type => $doc)
                <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <h2 class="font-semibold text-gray-900">{{ $doc->title() }}</h2>
                    <p class="text-xs text-gray-500">{{ __('policies.version_no', ['version' => Display::digits($doc->version)]) }} · {{ __('policies.effective', ['date' => Display::date($doc->liveDay())]) }}</p>
                    @if ($agreed[$type] ?? null)
                        <p class="mt-2 text-sm text-gray-700">{{ __('consents.ask.agreed_before', ['version' => Display::digits($agreed[$type])]) }}</p>
                        @if ($doc->changeSummary())<p class="mt-2 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900"><span class="font-medium">{{ __('consents.ask.changed') }}</span> {{ $doc->changeSummary() }}</p>@endif
                    @endif
                    <a href="{{ \App\Modules\Policies\Support\PolicyPages::url($type) }}" target="_blank" rel="noopener" class="mt-2 inline-block text-sm font-medium text-emerald-700 hover:underline">{{ __('consents.read_policy') }}</a>
                </div>
            @endforeach

            @if ($needs['age'])
                <fieldset class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <legend class="sr-only">{{ __('consents.age.question') }}</legend>
                    <p class="font-semibold text-gray-900">{{ __('consents.age.question') }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ __('consents.age.why') }}</p>
                    <div class="mt-2 flex flex-wrap items-center gap-x-2">@include('privacy::partials.age_question')</div>
                    @error('is_minor')<p class="error">{{ $message }}</p>@enderror
                </fieldset>
            @endif

            @if ($needs['guardian'])
                <fieldset class="space-y-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                    <legend class="sr-only">{{ __('consents.minor_title') }}</legend>
                    <p class="font-semibold text-gray-900">{{ __('consents.minor_title') }}</p>
                    @unless ($canSend)<p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" role="alert">{{ __('consents.msg.guardian_no_sms') }}</p>@endunless
                    @include('privacy::partials.guardian_fields', ['sendTo' => route('account.ask.code')])
                </fieldset>
            @endif

            @if ($docs !== [])
                <div>
                    <label class="flex items-start gap-2 text-sm text-gray-900">
                        <input type="checkbox" name="accept" value="1" @checked(old('accept') === '1') class="mt-0.5 h-4 w-4 shrink-0 rounded border-gray-300 text-emerald-600">
                        <span>{{ __('consents.accept_label') }}</span>
                    </label>
                    @error('accept')<p class="error">{{ $message }}</p>@enderror
                </div>
            @endif

            <button type="submit" class="btn-primary h-12 w-full justify-center rounded-lg text-base">{{ __($docs !== [] ? 'consents.agree_button' : 'consents.ask.go_on') }}</button>
        </form>

        @if ($mayWait)
            <form method="POST" action="{{ route('account.ask.later') }}" class="mt-3">
                @csrf
                <button type="submit" class="btn-secondary h-11 w-full justify-center">{{ __('consents.ask.later') }}</button>
                <p class="mt-1 text-center text-xs text-gray-500">{{ $canSend ? __('consents.ask.later_until', ['date' => Display::date($user->age_asked_at->copy()->timezone('Asia/Dhaka')->addDays((int) \App\Modules\Privacy\Support\Consents::setting('guardian_grace_days', 14)))]) : __('consents.ask.later_no_sms') }}</p>
            </form>
        @endif

        @if ($needs['guardian'])
            <p class="mt-4 text-center text-sm"><a href="{{ route('account.consents.index') }}#age" class="text-emerald-700 hover:underline">{{ __('consents.ask.wrong_answer') }}</a></p>
        @endif

        <div class="mt-8 border-t border-gray-200 pt-4 text-sm text-gray-600">
            <p>{{ __('consents.ask.still_open') }}</p>
            <div class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                <a href="{{ route('account.data_exports.index') }}" class="text-emerald-700 hover:underline">{{ __('consents.ask.copy') }}</a>
                <a href="{{ route('account.deletion.show') }}" class="text-emerald-700 hover:underline">{{ __('consents.delete_account') }}</a>
                <a href="{{ route('site.contact') }}" class="text-emerald-700 hover:underline">{{ __('site.nav.contact') }}</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="text-emerald-700 hover:underline">{{ __('account.logout') }}</button></form>
            </div>
        </div>
    </section>
</x-layouts.site>
