{{-- M81.16 Offices and institutions of a person, and invites to others. Needs $mine and $invites (OfficePerson with office). Added by hand (batch 48). --}}
<x-layouts.market :title="__('service_offices.title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.home') }}" class="hover:text-teal-700">← {{ __('account.menu') }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ __('service_offices.title') }}</h1>
        <p class="mt-1 text-gray-600">{{ __('service_offices.intro') }}</p>
        @include('service_offices::partials.said')
        @if ($invites->isNotEmpty())
            <section class="mt-5 rounded-2xl border border-teal-300 bg-teal-50 p-5">
                <h2 class="font-semibold text-teal-900">{{ __('service_offices.invites.title') }}</h2>
                @foreach ($invites as $person)
                    <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-teal-200 pt-3 text-sm">
                        <p class="min-w-0 flex-1 text-gray-900">{{ __('service_offices.invites.line', ['name' => $person->inviter?->name ?? '-', 'office' => $person->office->name]) }}<span class="block text-gray-700">{{ collect($person->rights())->map(fn ($r) => __('service_offices.rights.'.$r))->join(', ') }}</span></p>
                        <form method="POST" action="{{ route('account.service_offices.people.accept', $person->getKey()) }}">@csrf<button type="submit" class="btn-primary h-11">{{ __('service_offices.invites.accept') }}</button></form>
                        <form method="POST" action="{{ route('account.service_offices.people.decline', $person->getKey()) }}">@csrf<button type="submit" class="btn-secondary h-11">{{ __('service_offices.invites.decline') }}</button></form>
                    </div>
                @endforeach
            </section>
        @endif
        @if ($mine->isEmpty())
            <p class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-center text-gray-600">{{ __('service_offices.empty') }}</p>
        @else
            <ul class="mt-5 space-y-3">
                @foreach ($mine as $person)
                    <li><a href="{{ route('account.service_offices.show', $person->office) }}" class="flex flex-wrap items-center gap-2 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm hover:border-teal-400">
                        <span class="min-w-0 flex-1"><span class="block font-semibold text-gray-900">{{ $person->office->name }}</span><span class="block text-sm text-gray-600">{{ __('service_offices.kinds.'.$person->office->kind) }}</span></span>
                        @if ($person->office->isChecked())@include('service_offices::partials.mark')@endif
                        @if ($person->office->state !== 'active')<span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-semibold text-gray-700">{{ __('service_offices.states.'.$person->office->state) }}</span>@endif
                    </a></li>
                @endforeach
            </ul>
        @endif
        <p class="mt-5"><a href="{{ route('account.service_offices.create') }}" class="btn-primary h-12">{{ __('service_offices.add') }}</a></p>
    </div>
</x-layouts.market>
