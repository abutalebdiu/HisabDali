{{-- M30.02 The numbers now, as small cards. Needs $cells: list of [label, value]. Added by hand (batch 25). --}}
<dl class="mb-4 grid grid-cols-2 gap-2 text-sm sm:grid-cols-3 lg:grid-cols-4">
    @foreach ($cells as [$label, $value])<div class="card !p-3"><dt class="text-gray-600">{{ $label }}</dt><dd class="text-base font-semibold sm:text-lg">{{ $value }}</dd></div>@endforeach
</dl>
