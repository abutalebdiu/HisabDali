{{-- PG-P10 Contact: details from config/site.php (later from admin) and the message form. A detail left empty is not shown. --}}
<x-layouts.site :title="__('site.contact.title')">
    @include('site.partials.page-head', ['heading' => __('site.contact.title'), 'intro' => __('site.contact.intro')])

    <section class="mx-auto max-w-6xl px-4 py-14 flex flex-col gap-6 lg:flex-row lg:items-start">
        <div class="space-y-4 lg:w-5/12">
            @foreach ([['pin', 'address'], ['call', 'phone'], ['mail', 'email']] as [$icon, $key])
                @if (filled(config('hisabdali.site.contact.'.$key)))
                    <div class="flex gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                        @include('site.partials.icon-tile', ['icon' => $icon])
                        <div class="min-w-0 flex-1">
                            <p class="font-semibold text-gray-900">{{ __('site.contact.'.$key) }}</p>
                            <p class="mt-0.5 text-sm text-gray-600">{{ config('hisabdali.site.contact.'.$key) }}</p>
                        </div>
                    </div>
                @endif
            @endforeach
            {{-- The hours belong to the phone or the office: without one of them nothing is said. --}}
            @if (filled(config('hisabdali.site.contact.phone')) || filled(config('hisabdali.site.contact.address')))
            <div class="flex gap-4 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                @include('site.partials.icon-tile', ['icon' => 'clock'])
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-gray-900">{{ __('site.contact.hours') }}</p>
                    <p class="mt-0.5 text-sm text-gray-600">{{ __('site.contact.hours_value') }}</p>
                </div>
            </div>
            @endif
            <a href="{{ route('site.help') }}" class="flex gap-4 rounded-2xl border border-emerald-200 bg-emerald-50 p-5 hover:bg-emerald-100">
                @include('site.partials.icon-tile', ['icon' => 'doc'])
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-gray-900">{{ __('site.help.title') }}</p>
                    <p class="mt-0.5 text-sm text-gray-600">{{ __('site.help.intro') }}</p>
                </div>
                <span class="self-center text-emerald-700">@include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-5 w-5'])</span>
            </a>
        </div>

        @if (session('sent'))
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-8 text-center shadow-sm lg:flex-1" role="status">
            <span class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-600 text-white">@include('site.partials.icon', ['name' => 'check', 'class' => 'h-7 w-7'])</span>
            <p class="mt-4 text-lg font-semibold text-emerald-900">{{ __('site_messages.contact_sent', ['number' => \App\Support\Display::digits((string) session('sent'))]) }}</p>
            <div class="mt-5 flex flex-wrap justify-center gap-3">
                <a href="{{ route('site.help') }}" class="btn-secondary h-11 justify-center px-5">{{ __('site.nav.help') }}</a>
                <a href="{{ route('home') }}" class="btn-primary h-11 justify-center px-5">{{ __('site.nav.home') }}</a>
            </div>
        </div>
        @else
        <form method="POST" action="{{ route('site.contact.store') }}" class="rounded-2xl border border-gray-200 bg-white p-6 shadow-sm sm:p-8 lg:flex-1">
            @csrf
            <div class="flex items-center gap-3">
                @include('site.partials.icon-tile', ['icon' => 'chat', 'size' => 'h-10 w-10'])
                <h2 class="text-xl font-bold text-gray-900">{{ __('site.contact.form_title') }}</h2>
            </div>
            <div class="mt-6 grid gap-5 sm:grid-cols-2">
                <x-auth.input name="name" icon="user" :label="__('site.contact.name')" maxlength="100" required autocomplete="name" :value="auth()->user()?->name" :help="__('site.auth.name_help')" />
                <x-auth.input name="mobile" icon="phone" type="tel" :label="__('site.contact.mobile')" required inputmode="tel" autocomplete="tel" maxlength="20" placeholder="০১৭১২-৩৪৫৬৭৮" :value="auth()->user()?->localMobile()" :help="__('site.contact.help_mobile')" />
                <div class="sm:col-span-2">
                    <x-auth.input name="subject" icon="doc" :label="__('site.contact.subject')" maxlength="150" required />
                </div>
                <div class="sm:col-span-2">
                    <x-form.textarea name="message" :label="__('site.contact.message')" maxlength="1000" required rows="5" :help="__('site.contact.help_message')" class="h-32" />
                </div>
            </div>
            <div class="mt-6 flex">
                <button type="submit" class="btn-primary h-12 w-full justify-center text-base sm:w-auto sm:px-8">{{ __('site.contact.send') }} @include('site.partials.icon', ['name' => 'arrow', 'class' => 'h-4 w-4'])</button>
            </div>
        </form>
        @endif
    </section>
</x-layouts.site>
