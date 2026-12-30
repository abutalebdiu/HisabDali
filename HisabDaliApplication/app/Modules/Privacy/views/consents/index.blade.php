{{--
    M26.04 "আমার সম্মতি" (PG-A68 → "গোপনীয়তা" on the website): /account/consents. Written by hand.
    1. A banner when terms or privacy need new agreement (MSG-M26.04-03) with the box
       MSG-M26.04-02, not ticked in advance.
    2. Terms and privacy: state, version agreed, date; links to the full text.
    3. AI entry and offers: state and a switch; a minor switching on needs the guardian's code.
    4. Age (batch 49): what was said, "I am 18 now" for somebody under 18, and how a guardian asks for something.
    5. My data: own data requests and a form for a new one; the account delete link.
--}}
@php
    use App\Modules\AccountSecurity\Support\AccountDeletion;
    use App\Support\Display;
    $stateClass = fn ($state) => match ($state) {
        'granted' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'outdated' => 'bg-amber-50 text-amber-800 ring-amber-200',
        default => 'bg-gray-100 text-gray-600 ring-gray-200',
    };
    $links = array_map(\App\Modules\Policies\Support\PolicyPages::url(...), ['terms' => 'terms', 'privacy' => 'privacy']);
@endphp

<x-layouts.site :title="__('consents.title')">
    @include('site.partials.page-head', [
        'heading' => __('consents.title'),
        'intro' => __('consents.intro'),
        'parent' => [__('devices.back'), route('account.home')],
    ])

    <section class="mx-auto max-w-3xl px-4 py-8">
        @include('account_security::partials.security_nav', ['active' => 'consents'])
        @include('account_security::partials.flash')

        {{-- 1. New version needs agreement --}}
        @if ($pending !== [])
            <form method="POST" action="{{ route('account.consents.agree') }}" class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 p-5" novalidate>
                @csrf
                <h2 class="text-lg font-bold text-amber-900">{{ __('consents.summary_title') }}</h2>
                <p class="mt-1 text-sm text-amber-900">{{ __('consents.reconsent_needed', ['policy' => collect($pending)->map(fn ($t) => __('consents.options.consent_type.'.$t))->implode(', ')]) }}</p>
                <ul class="mt-2 text-sm">
                    @foreach ($pending as $type)
                        @if ($links[$type])
                            <li><a href="{{ $links[$type] }}" class="text-emerald-700 hover:underline" target="_blank" rel="noopener">{{ __('consents.options.consent_type.'.$type) }} {{ Display::digits($states[$type]['current_version']) }} · {{ __('consents.read_policy') }}</a></li>
                        @endif
                    @endforeach
                </ul>
                <label class="mt-3 flex items-start gap-2 text-sm text-gray-900">
                    <input type="checkbox" name="accept" value="1" class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">
                    <span>{{ __('consents.accept_label') }}</span>
                </label>
                @error('accept')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
                <button type="submit" class="btn-primary mt-4 h-11 justify-center px-5">{{ __('consents.agree_button') }}</button>
            </form>
        @endif

        {{-- 2. Terms and privacy --}}
        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="font-bold text-gray-900">{{ __('consents.required_title') }}</h2>
            <p class="mt-1 text-xs text-gray-500">{{ __('consents.required_note') }}</p>
            <ul class="mt-3 divide-y divide-gray-100">
                @foreach (['terms', 'privacy'] as $type)
                    @php $s = $states[$type]; @endphp
                    <li class="flex flex-wrap items-start justify-between gap-2 py-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">{{ __('consents.options.consent_type.'.$type) }}</p>
                            <p class="text-xs text-gray-500">
                                @if ($s['state'] === 'granted' && $s['agreed_version'] !== $s['current_version'] && $s['current_version']){{ __('consents.newer_text', ['version' => Display::digits($s['current_version'])]) }} @endif @if ($s['agreed_version']){{ __('consents.version', ['version' => Display::digits($s['agreed_version'])]) }}@endif
                                @if ($s['at']) · {{ __('consents.agreed_on', ['date' => Display::date($s['at'])]) }}@endif
                                @if ($s['by_guardian']) · {{ __('consents.by_guardian_note') }}@endif
                            </p>
                            @if ($links[$type])<a href="{{ $links[$type] }}" class="text-xs text-emerald-700 hover:underline" target="_blank" rel="noopener">{{ __('consents.read_policy') }}</a>@endif
                        </div>
                        <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $stateClass($s['state']) }}">{{ __('consents.options.state.'.$s['state']) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- 3. Optional --}}
        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="font-bold text-gray-900">{{ __('consents.optional_title') }}</h2>

            @if ($user->is_minor)
                <div class="mt-3 rounded-lg bg-sky-50 px-3 py-3 text-sm text-sky-900">
                    <p class="font-medium">{{ __('consents.minor_title') }}</p>
                    <p>{{ __('consents.minor_help') }}</p>
                    @if ($guardian)
                        <p class="mt-1">{{ __('consents.guardian_on_record', ['name' => $guardian['name'], 'relation' => __('consents.options.guardian_relation.'.$guardian['relation']), 'mobile' => Display::digits($guardianMasked)]) }}</p>
                        <form method="POST" action="{{ route('account.consents.guardian_code') }}" class="mt-2" novalidate>
                            @csrf
                            <button type="submit" class="btn-secondary h-10 justify-center px-4">{{ $guardianWaiting ? __('account_otp.resend') : __('consents.guardian_send') }}</button>
                        </form>
                    @endif
                    <details class="mt-2" @if (! $guardian || $errors->has('guardian_mobile') || $errors->has('guardian_name')) open @endif>
                        <summary class="cursor-pointer text-sky-800">{{ __('consents.guardian_new') }}</summary>
                        <form method="POST" action="{{ route('account.consents.guardian_code') }}" class="mt-3 grid gap-3 sm:grid-cols-2" novalidate>
                            @csrf
                            <input type="hidden" name="new_guardian" value="1">
                            <x-form.text name="guardian_name" :label="__('consents.fields.guardian_name')" required maxlength="100" />
                            <x-form.mobile name="guardian_mobile" :label="__('consents.fields.guardian_mobile')" required />
                            <x-form.select name="guardian_relation" :label="__('consents.fields.guardian_relation')" required :options="__('consents.options.guardian_relation')" />
                            <div class="flex items-end"><button type="submit" class="btn-secondary h-10 justify-center px-4">{{ __('consents.guardian_send') }}</button></div>
                        </form>
                    </details>
                </div>
            @endif

            <ul class="mt-3 divide-y divide-gray-100">
                @foreach (['ai_processing' => __('consents.ai_help'), 'marketing' => __('consents.marketing_help')] as $type => $help)
                    @php $s = $states[$type]; $on = $s['state'] === 'granted'; @endphp
                    <li class="py-3">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="min-w-0 max-w-xl">
                                <p class="font-medium text-gray-900">{{ __('consents.options.consent_type.'.$type) }}</p>
                                <p class="text-xs text-gray-500">{{ $help }}</p>
                                @if ($s['at'])<p class="text-xs text-gray-500">{{ __('consents.agreed_on', ['date' => Display::date($s['at'])]) }}@if ($s['by_guardian']) · {{ __('consents.by_guardian_note') }}@endif</p>@endif
                            </div>
                            <span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ring-1 ring-inset {{ $stateClass($s['state']) }}">{{ __('consents.options.state.'.$s['state']) }}</span>
                        </div>
                        <form method="POST" action="{{ route('account.consents.optional') }}" class="mt-2 flex flex-wrap items-end gap-2" novalidate>
                            @csrf
                            <input type="hidden" name="type" value="{{ $type }}">
                            <input type="hidden" name="on" value="{{ $on ? 0 : 1 }}">
                            @if (! $on && $user->is_minor)
                                <div class="w-40">
                                    <x-form.text name="code" :id="'code_'.$type" :label="__('consents.fields.code')" required inputmode="numeric" maxlength="6" autocomplete="one-time-code" />
                                </div>
                            @endif
                            <button type="submit" @class(['h-10 justify-center px-4', 'btn-secondary' => $on, 'btn-primary' => ! $on])>{{ $on ? __('consents.turn_off') : __('consents.turn_on') }}</button>
                        </form>
                        @if ($type === 'ai_processing' && ! $on)
                            <p class="mt-2 text-xs text-gray-500">{{ __('consents.msg.ai_granted') }}</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        @include('privacy::consents._age')

        {{-- 5. My data --}}
        <div class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
            <h2 class="font-bold text-gray-900">{{ __('consents.my_data_title') }}</h2>
            <p class="mt-1 text-sm text-gray-600">{{ __('consents.my_data_help') }}</p>

            @if ($requests->isEmpty())
                <p class="mt-3 text-sm text-gray-500">{{ __('consents.no_requests') }}</p>
            @else
                <ul class="mt-3 divide-y divide-gray-100 text-sm">
                    @foreach ($requests as $req)
                        <li class="flex flex-wrap items-start justify-between gap-2 py-2">
                            <div>
                                <p class="font-medium text-gray-900">{{ __('data_requests.options.request_type.'.$req->request_type) }}</p>
                                <p class="text-xs text-gray-500">{{ Display::date($req->created_at) }} · {{ __('data_requests.fields.due_at') }}: {{ AccountDeletion::date($req->due_at) }}</p>
                                @if ($req->decision_note && $req->status !== 'in_progress')<p class="text-xs text-gray-700">{{ $req->decision_note }}</p>@endif
                            </div>
                            @include('privacy::data_requests._status', ['status' => $req->status])
                        </li>
                    @endforeach
                </ul>
            @endif

            <form method="POST" action="{{ route('account.data_requests.store') }}" class="mt-4 grid gap-3 sm:grid-cols-2" novalidate>
                @csrf
                <x-form.select name="request_type" :label="__('data_requests.fields.request_type')" required :options="__('data_requests.options.request_type')" />
                <x-form.textarea name="note" :label="__('data_requests.fields.note')" maxlength="500" rows="2" />
                <div><button type="submit" class="btn-secondary h-11 justify-center px-5">{{ __('consents.request_submit') }}</button></div>
            </form>

            <p class="mt-4 text-sm">
                @if ($deletion)
                    <a href="{{ route('account.deletion.show') }}" class="text-red-700 hover:underline">{{ __('consents.deletion_open') }}: {{ AccountDeletion::date($deletion->effective_at) }}</a>
                @elseif (Route::has('account.deletion.show'))
                    <a href="{{ route('account.deletion.show') }}" class="text-red-700 hover:underline">{{ __('consents.delete_account') }}</a>
                @endif
            </p>
        </div>
    </section>
</x-layouts.site>
