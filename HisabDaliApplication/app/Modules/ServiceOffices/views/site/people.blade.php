{{-- M81.16 People of an office, for who runs it. Needs $office, $me, $people and $invited (with user). A number shows only its last digits. Added by hand (batch 48). --}}
@php
    use App\Modules\AccountSecurity\Support\Mobile; use App\Modules\ServiceOffices\Support\OfficeRules; use App\Support\Display;
    $t = fn (string $k, array $v = []) => __('service_offices.people.'.$k, $v); $box = 'mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm'; $last = fn ($p) => $t('number', ['last' => Display::digits((string) Mobile::last4($p->user?->mobile))]);
@endphp
<x-layouts.market :title="$t('title').', '.$office->name" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        @include('service_offices::partials.head', ['here' => 'people'])
        <section class="{{ $box }}">
            <h2 class="font-semibold text-gray-900">{{ $t('title') }}</h2>
            @foreach ($people as $person)
                @php $self = (string) $person->user_id === (string) $me->user_id; $id = (string) $person->getKey(); @endphp
                <div class="mt-4 border-t border-gray-100 pt-4 text-sm">
                    <p class="font-semibold text-gray-900">{{ $person->user?->name ?? '-' }} @if ($self)<span class="font-normal text-gray-500">({{ $t('you') }})</span>@endif <span class="font-normal text-gray-500">{{ $last($person) }}</span></p>
                    <p class="text-gray-700">{{ collect($person->rights())->map(fn ($r) => __('service_offices.rights.'.$r))->join(', ') }}</p>
                    <details class="mt-2">
                        <summary class="cursor-pointer font-medium text-teal-700">{{ $t('change') }}</summary>
                        <form method="POST" action="{{ route('account.service_offices.people.update', [$office, $id]) }}" class="mt-3 space-y-3">@csrf @method('PUT') @include('service_offices::partials.rights', ['have' => $person->rights(), 'own' => $id])<button type="submit" class="btn-primary h-11">{{ $t('save') }}</button></form>
                        @unless ($self)
                            <form method="POST" action="{{ route('account.service_offices.people.destroy', [$office, $id]) }}" class="mt-4 border-t border-gray-100 pt-3">@csrf @method('DELETE')<p class="text-gray-600">{{ $t('remove_help') }}</p><button type="submit" class="btn-danger mt-2 h-11">{{ $t('remove') }}</button></form>
                        @endunless
                    </details>
                </div>
            @endforeach
        </section>
        @if ($invited->isNotEmpty())
            <section class="{{ $box }}">
                <h2 class="font-semibold text-gray-900">{{ $t('invited') }}</h2>
                @foreach ($invited as $person)
                    <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-3 text-sm"><p class="min-w-0 flex-1">{{ $last($person) }}<span class="block text-gray-600">{{ collect($person->rights())->map(fn ($r) => __('service_offices.rights.'.$r))->join(', ') }}</span></p>
                        <form method="POST" action="{{ route('account.service_offices.people.destroy', [$office, $person->getKey()]) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary h-10">{{ $t('take_back') }}</button></form></div>
                @endforeach
            </section>
        @endif
        @if ($office->state !== 'closed')
            <form method="POST" action="{{ route('account.service_offices.people.store', $office) }}" class="{{ $box }} space-y-4" novalidate>
                @csrf
                <h2 class="font-semibold text-gray-900">{{ $t('invite') }}</h2>
                <p class="text-sm text-gray-600">{{ $t('invite_help', ['days' => Display::number((int) OfficeRules::get('invite_days'))]) }}</p>
                <x-form.mobile name="mobile" :label="__('service_offices.fields.mobile')" required class="h-12" />
                @include('service_offices::partials.rights', ['have' => array_filter((array) old('rights', ['ask']), is_string(...)), 'own' => 'new'])
                @error('rights')<p class="error">{{ $message }}</p>@enderror
                <button type="submit" class="btn-primary h-12 w-full text-base sm:w-auto">{{ $t('send') }}</button>
            </form>
        @endif
    </div>
</x-layouts.market>
