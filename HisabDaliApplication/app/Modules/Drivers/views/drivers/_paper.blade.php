{{-- M37.02 One picture: kept or not, a link for who may look, and taking it away. Needs $driver, $paper (or null), $open. Added by hand (batch 21). --}}
<span class="flex items-center gap-2">
    @if ($paper === null)
        <span class="text-gray-500">{{ __('drivers.not_kept') }}</span>
    @else
        @if ($open)<a href="{{ route('panel.drivers.paper', [$driver, $paper]) }}" target="_blank" rel="noopener" class="btn-link !px-1">{{ __('drivers.look') }}</a>@else<span>{{ __('drivers.kept') }}</span>@endif
        @allowed('transport.vehicle.driver.manage')<form method="POST" action="{{ route('panel.drivers.paper.remove', [$driver, $paper]) }}" onsubmit="return confirm(@js(__('drivers.remove_confirm')))">@csrf @method('DELETE')<button type="submit" class="btn-link !px-1 !text-red-700">{{ __('drivers.remove') }}</button></form>@endallowed
    @endif
</span>
