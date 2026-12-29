{{-- M68.02 "৳৪৫০ প্রতি অতিথি, কমপক্ষে ১০০ জনের দাম". Needs $p. Added by hand (batch 40). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
{{ Money::show($p->price_paisa) }} {{ __('event_packages.price_words.'.$p->price_by) }}@if ($p->least_guests), {{ __('event_packages.least', ['n' => Display::number($p->least_guests)]) }}@endif
