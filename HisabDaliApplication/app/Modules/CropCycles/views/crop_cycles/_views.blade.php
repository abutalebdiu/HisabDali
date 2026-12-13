{{-- M06.01 Crop cycles: list / season plan switch, shared by both pages. Written by hand. --}}
<div class="flex gap-1 rounded-xl bg-white border border-gray-200 p-1 w-fit mb-4">
    @foreach (['list', 'plan'] as $key)
        <a href="{{ route('panel.crop_cycles.index', $key === 'plan' ? ['view' => 'plan', 'year' => $year] : []) }}"
           @class(['px-3 py-1 rounded-lg text-sm whitespace-nowrap', 'bg-gray-900 text-white' => $view === $key, 'text-gray-700 hover:bg-gray-100' => $view !== $key])>{{ __('crop_cycles.views.'.$key) }}</a>
    @endforeach
</div>
