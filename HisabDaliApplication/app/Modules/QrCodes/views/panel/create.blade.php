{{-- M35.01 Records without a QR code: tick and make. Needs $kinds, $kind, $records, $search. Added by hand (batch 18). --}}
@php use App\Modules\QrCodes\Support\QrSubjects; @endphp
<x-layouts.panel :title="__('qr_codes.new')">
    <a href="{{ route('panel.qr_codes.index') }}" class="btn-link !px-0">← {{ __('qr_codes.title') }}</a>
    <h1 class="mt-2 text-xl font-semibold sm:text-2xl">{{ __('qr_codes.new') }}</h1>
    <p class="mt-1 mb-4 max-w-3xl text-sm text-gray-600">{{ __('qr_codes.create_intro') }}</p>
    <nav class="mb-3 flex flex-wrap gap-2" aria-label="{{ __('qr_codes.fields.kind') }}">
        @foreach ($kinds as $k)
            <a href="{{ route('panel.qr_codes.create', ['kind' => $k]) }}" @if ($kind === $k) aria-current="page" @endif @class(['rounded-full px-3 py-1.5 text-sm ring-1 ring-inset', 'bg-emerald-600 text-white ring-emerald-600' => $kind === $k, 'bg-white text-gray-700 ring-gray-300' => $kind !== $k])>{{ __('qr_codes.kinds.'.$k) }}</a>
        @endforeach
    </nav>
    <p class="mb-3 text-sm text-gray-600">{{ __('qr_codes.make_help.'.$kind) }}</p>
    @if ($kind !== 'business')
        <form method="GET" action="{{ route('panel.qr_codes.create') }}" class="mb-4 flex flex-wrap gap-2" role="search">
            <input type="hidden" name="kind" value="{{ $kind }}">
            <input type="search" name="q" value="{{ $search }}" class="input max-w-xs" aria-label="{{ __('ui.search') }}" placeholder="{{ __('ui.search') }}">
            <button type="submit" class="btn-secondary">{{ __('ui.search') }}</button>
            @if ($search !== '')<a href="{{ route('panel.qr_codes.create', ['kind' => $kind]) }}" class="btn-link">{{ __('ui.clear') }}</a>@endif
        </form>
    @endif
    @error('subjects')<p class="error mb-3">{{ $message }}</p>@enderror
    @if ($records->isEmpty())
        <p class="card text-gray-600">{{ $search === '' ? __('qr_codes.create_empty') : __('ui.no_match') }}</p>
    @else
        <form method="POST" action="{{ route('panel.qr_codes.store') }}">
            @csrf
            <input type="hidden" name="kind" value="{{ $kind }}">
            <ul class="card divide-y divide-gray-100 !py-1 text-sm">
                @foreach ($records as $record)
                    @php $label = QrSubjects::label($record); @endphp
                    <li><label class="flex cursor-pointer items-center gap-3 py-2.5"><input type="checkbox" name="subjects[]" value="{{ $record->getKey() }}" class="h-4 w-4" @checked($kind === 'business' || in_array((string) $record->getKey(), (array) old('subjects', []), true))>
                        <span class="min-w-0"><span class="font-medium">{{ $label['name'] }}</span>@if ($label['code'] !== '')<span class="block text-xs text-gray-500">{{ $label['code'] }}@if ($kind === 'lot') · {{ App\Support\Display::date($record->lot_date) }}@elseif ($kind === 'asset') · {{ $record->typeLabel() }}@endif</span>@endif</span></label></li>
                @endforeach
            </ul>
            <button type="submit" class="btn-primary mt-4">{{ __('qr_codes.make') }}</button>
        </form>
        <div class="mt-4">{{ $records->links() }}</div>
    @endif
</x-layouts.panel>
