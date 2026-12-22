{{--
    M37.04 The papers of one vehicle, with links to add or renew them on the
    Documents pages. Needs $vehicle and $papers (VehiclePapers::states of
    this vehicle). Papers not needed and not there are left out, unless none
    is needed at all. Added by hand (batch 21).
--}}
@php
    use App\Models\Document; use App\Modules\Documents\Support\DocumentOwners; use App\Support\Display;
    $open = DocumentOwners::canView($vehicle);
    $back = '/'.ltrim(request()->path(), '/');
    $shown = array_filter($papers, fn (array $p) => $p['state'] !== 'none');
@endphp
@if ($shown === [])
    <p class="text-sm text-gray-600">{{ __('vehicles.papers.states.none') }}</p>
@else
    <ul class="divide-y divide-gray-100 text-sm">
        @foreach ($shown as $type => $paper)
            <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2">
                <div class="min-w-0">
                    @if ($paper['document'] && $open)<a href="{{ route('panel.documents.show', $paper['document']) }}" class="btn-link !px-0 font-medium">{{ Document::kindLabel($type) }}</a>@else<span class="font-medium">{{ Document::kindLabel($type) }}</span>@endif
                    @if ($paper['document']?->expires_on)<span class="block text-xs text-gray-600">{{ $paper['left'] < 0 ? __('vehicles.papers.was_until', ['day' => Display::date($paper['document']->expires_on)]) : __('vehicles.papers.until', ['day' => Display::date($paper['document']->expires_on)]) }}@if ($paper['state'] === 'soon') · {{ __('vehicles.papers.left', ['days' => Display::number($paper['left'])]) }}@endif</span>@endif
                </div>
                <div class="flex items-center gap-2">
                    @include('vehicles::partials.paper_state', ['state' => $paper['state']])
                    @if ($open && $vehicle->isActive())
                        @if ($paper['document'] === null)
                            @allowed('core.document.document.create')<a href="{{ route('panel.documents.create', ['owner' => 'asset:'.$vehicle->getKey(), 'kind' => $type, 'back' => $back]) }}" class="btn-link !px-1">{{ __('vehicles.papers.add') }}</a>@endallowed
                        @elseif (in_array($paper['state'], ['over', 'soon'], true))
                            @allowed('core.document.document.create')<a href="{{ route('panel.documents.renew', $paper['document']) }}" class="btn-link !px-1">{{ __('vehicles.papers.renew') }}</a>@endallowed
                        @elseif ($paper['state'] === 'no_date')
                            @allowed('core.document.document.update')<a href="{{ route('panel.documents.edit', $paper['document']) }}" class="btn-link !px-1">{{ __('vehicles.papers.write_date') }}</a>@endallowed
                        @endif
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@endif
