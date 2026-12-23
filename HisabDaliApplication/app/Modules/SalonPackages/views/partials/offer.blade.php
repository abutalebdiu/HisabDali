{{-- M42.03 What is in an offer, in a few words. Needs $plan (with services). Added by hand (batch 26). --}}
@php
    $bits = $plan->isCard()
        ? array_filter([$plan->services_bp > 0 ? __('salon_packages.off_services', ['n' => \App\Support\Display::number($plan->services_bp / 100)]) : null, $plan->goods_bp > 0 ? __('salon_packages.off_goods', ['n' => \App\Support\Display::number($plan->goods_bp / 100)]) : null])
        : $plan->services->map(fn ($s) => $s->label().' '.__('salon_packages.n_times', ['n' => \App\Support\Display::number($s->pivot->uses)]))->all();
@endphp
{{ implode(', ', $bits) }}
