{{-- M01.07 Helpline card (BR-M01.07-07): support.phone and hours with a call button; hidden while support.phone is empty. Added by hand. $helpline from HelpSettings::helpline(). --}}
@php use App\Support\Display; @endphp
@if ($helpline)
    <div class="card !p-4 flex flex-wrap items-center justify-between gap-3 bg-emerald-50/60">
        <p class="text-sm text-gray-800">
            {{ $helpline['hours'] !== ''
                ? __('help.helpline', ['phone' => Display::digits($helpline['phone']), 'hours' => $helpline['hours']])
                : __('help.helpline_no_hours', ['phone' => Display::digits($helpline['phone'])]) }}
        </p>
        <a href="tel:{{ $helpline['tel'] }}" class="btn-primary">@include('site.partials.icon', ['name' => 'call', 'class' => 'h-4 w-4']) {{ __('help.call') }}</a>
    </div>
@endif
