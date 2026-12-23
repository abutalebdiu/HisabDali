{{-- M30.02 Big buttons for what can be written here. Needs $of (key), $kinds. Added by hand (batch 25). --}}
@if ($kinds !== [])
    @allowed('agri.livestock.record.create')
        <section class="mb-4" aria-label="{{ __('livestock.write') }}">
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6">
                @foreach ($kinds as $k)<a href="{{ route('panel.livestock.records.create', ['of' => $of, 'kind' => $k]) }}" class="flex min-h-12 items-center justify-center rounded-xl border border-gray-200 bg-white px-2 py-3 text-center text-sm font-medium text-emerald-800 shadow-sm hover:bg-emerald-50">{{ __('livestock.records.'.$k) }}</a>@endforeach
            </div>
        </section>
    @endallowed
@endif
