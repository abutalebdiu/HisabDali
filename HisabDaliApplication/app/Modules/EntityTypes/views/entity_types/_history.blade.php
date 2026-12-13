{{-- M31.06 Change history of a type or a field, read from the audit log (FR-M31.06-12). Added by hand. --}}
@php use App\Support\Display; @endphp
<div class="card">
    <h2 class="font-semibold mb-2">{{ __('entity_types.history') }}</h2>
    @forelse ($history as $log)
        <div class="border-t border-gray-100 py-2 text-sm">
            <p class="font-medium">{{ $log->summary }}</p>
            <p class="text-xs text-gray-500">
                {{ Display::digits($log->created_at->timezone('Asia/Dhaka')->format('d-m-Y H:i')) }}
                @if ($log->actor_name) · {{ $log->actor_name }} @endif
                @if (isset($log->meta['fields_version'])) · {{ __('entity_types.version') }} {{ Display::number($log->meta['fields_version']) }} @endif
            </p>
            @if (! empty($log->meta['reason']))
                <p class="text-xs text-gray-600 mt-0.5">{{ $log->meta['reason'] }}</p>
            @endif
        </div>
    @empty
        <p class="text-sm text-gray-500">{{ __('entity_types.no_history') }}</p>
    @endforelse
</div>
