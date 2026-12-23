{{-- M40.03 What an owner is owed, in words. Needs $paisa. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; @endphp
@if ($paisa > 0)<span class="font-medium text-amber-800">{{ __('bus_shares.owed', ['amount' => Money::show($paisa)]) }}</span>@elseif ($paisa < 0)<span class="font-medium text-sky-700">{{ __('bus_shares.owed_ahead', ['amount' => Money::show($paisa)]) }}</span>@else<span class="text-emerald-700">{{ __('bus_shares.owed_none') }}</span>@endif
