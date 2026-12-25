{{-- M55.01 How many are let, empty, used by the owner or under repair. Needs $counts; $house (id) for the links. Added by hand (batch 33). --}}
@php use App\Support\Display; @endphp
<dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
    @foreach (['let' => 'text-emerald-800', 'empty' => 'text-amber-800', 'own' => 'text-gray-800', 'repair' => 'text-gray-800'] as $key => $color)
        <a href="{{ route('panel.rent_units.index', array_filter(['state' => $key, 'house' => $house ?? null])) }}" class="rounded-lg border border-gray-200 bg-white px-3 py-2 hover:border-gray-300"><dt class="text-sm text-gray-600">{{ __('rent_units.options.state.'.$key) }}</dt><dd class="text-2xl font-semibold {{ $color }}">{{ Display::number($counts[$key]) }}</dd></a>
    @endforeach
</dl>
