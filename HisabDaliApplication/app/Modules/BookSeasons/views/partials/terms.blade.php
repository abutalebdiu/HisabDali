{{-- M66.04 The terms of a publisher in one line. Needs $term (or null). Added by hand (batch 40). --}}
@php use App\Support\Display; @endphp
@if ($term === null){{ __('publisher_returns.terms.none') }}@else{{ implode(' · ', array_filter([$term->return_days === null ? null : __('publisher_returns.terms.days', ['n' => Display::number($term->return_days)]), $term->most_percent_bp === null ? null : __('publisher_returns.terms.percent', ['n' => Display::quantity($term->most_percent_bp / 100)]), $term->words])) }}@endif
