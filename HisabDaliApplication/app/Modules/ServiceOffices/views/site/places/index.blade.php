{{-- M81.16 Places of an office. In the shape of "php artisan hisab:crud service_office_places", written by hand for the website's account area. Needs $office, $me and $places (with contact). Added by hand (batch 48). --}}
@php use App\Support\Display; $t = fn (string $k) => __('service_offices.places.'.$k); $may = $me->may('manage') && $office->state !== 'closed'; @endphp
<x-layouts.market :title="$t('title').', '.$office->name" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        @include('service_offices::partials.head', ['here' => 'places'])
        <ul class="mt-5 grid gap-4 sm:grid-cols-2">
            @forelse ($places as $place)
                <li class="flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="flex-1 text-sm"><p class="font-semibold text-gray-900">{{ $place->label }}</p><p class="mt-1 break-words text-gray-600">{{ Display::digits($place->address_line) }}</p><p class="text-gray-600">{{ $place->areaLabel() }}</p>
                        <p class="mt-1 text-gray-600">{{ $t('contact') }}: {{ $place->contact?->name ?? $t('contact_none') }}</p></div>
                    @if ($may)
                        <div class="flex flex-wrap gap-2"><a href="{{ route('account.service_offices.places.edit', [$office, $place]) }}" class="btn-secondary h-10">{{ $t('change') }}</a>
                            <form method="POST" action="{{ route('account.service_offices.places.destroy', [$office, $place]) }}">@csrf @method('DELETE')<button type="submit" class="btn-secondary h-10 !text-red-700">{{ $t('drop') }}</button></form></div>
                    @endif
                </li>
            @empty
                <li class="rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-center text-gray-600 sm:col-span-2">{{ $t('empty') }}</li>
            @endforelse
        </ul>
        @if ($may)<p class="mt-5"><a href="{{ route('account.service_offices.places.create', $office) }}" class="btn-primary h-12">{{ $t('add') }}</a></p>@endif
    </div>
</x-layouts.market>
