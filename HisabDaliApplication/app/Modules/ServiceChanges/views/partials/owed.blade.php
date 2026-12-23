{{-- M81.08 On the booking form: somebody who still owes the charge of a late cancel reads it before filling anything in, with a way to the bill. Needs $user (or null). Added by hand (batch 23). --}}
@php use App\Modules\Ledger\Support\Money; use App\Modules\ServiceChanges\Support\Cancels; use App\Support\Display; $owed = $user === null ? collect() : Cancels::owedBy((string) $user->getKey()); @endphp
@foreach ($owed as $bill)
    @continue ($bill->booking === null)
    <p class="mt-4 rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900" role="alert">{{ __('service_changes.owed', ['number' => Display::digits($bill->booking->number), 'amount' => Money::show($bill->left()), 'provider' => $bill->provider_name]) }}
        <a href="{{ route('services.booking', $bill->booking->number) }}" class="mt-2 flex h-11 w-fit items-center rounded-xl bg-teal-600 px-5 font-semibold text-white hover:bg-teal-700">{{ __('service_changes.owed_link') }}</a></p>
@endforeach
