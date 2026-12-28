{{-- M64.04 On the page of a build good: when its company changed the price last. Needs $item, $costs. Added by hand (batch 39). --}}
@php $lastChange = \App\Modules\PriceChanges\Support\ChangeBook::last(\App\Support\Access\CurrentBusiness::get(), (string) $item->id); @endphp
@if ($lastChange !== null)
    <p class="mt-2 text-sm">{{ __('price_changes.last', ['day' => \App\Support\Display::date($lastChange->change->holds_from), 'name' => $lastChange->change->company()]) }} <a href="{{ route('panel.price_changes.good', $item->id) }}" class="btn-link !px-0">{{ __('price_changes.last_all') }}</a></p>
@endif
