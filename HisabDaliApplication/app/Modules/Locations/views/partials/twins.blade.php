{{-- M03.09 Upazilas that may be one place written twice, each with the way to put them together (batch 51, by hand). Needs $twins (PlaceTwins::pairs). --}}
@if ($twins->isNotEmpty())
    <section class="card mb-4" id="twins">
        <h2 class="font-semibold">{{ __('locations.twins.title') }} ({{ \App\Support\Display::number($twins->count()) }})</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('locations.twins.intro') }}</p>
        <ul class="mt-2 divide-y divide-gray-100 text-sm">
            @foreach ($twins as $pair)
                <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2">
                    <span class="min-w-0 flex-1">
                        @foreach ([$pair['from'], $pair['to']] as $one)<a href="{{ route('admin.locations.show', ['upazila', $one->getKey()]) }}" class="font-medium text-indigo-700 hover:underline">{{ $one->name_bn }}@if ($one->name_en) ({{ $one->name_en }})@endif</a>@if ($loop->first) · @endif @endforeach
                        <span class="block text-xs text-gray-500">{{ $pair['to']->district?->label() }} · {{ implode(', ', array_map(fn (string $why) => __('locations.twins.why.'.$why), $pair['why'])) }}</span>
                    </span>
                    @allowed('admin.location.update')<a href="{{ route('admin.locations.change', ['upazila', $pair['from']->getKey(), 'target' => $pair['to']->getKey()]) }}" class="btn-secondary">{{ __('locations.twins.merge') }}</a>@endallowed
                </li>
            @endforeach
        </ul>
    </section>
@endif
