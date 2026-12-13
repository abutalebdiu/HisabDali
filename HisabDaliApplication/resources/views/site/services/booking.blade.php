{{--
    PG-P34 বুকিংয়ের অবস্থা / Booking status (M81.06, M81.08): the booking number,
    the five steps (requested, confirmed, on the way, started, done), the
    provider and the locked price. Cancelling is free until the provider is
    on the way; pay after the work; warranty from the day it is done.
--}}
@php use App\Support\Display; use App\Support\Site\SampleCatalog as C; use App\Support\Site\SampleServices as S;
    $b = $booking; $at = array_search($b['step'], S::STEPS, true);
    $option = array_values(array_filter($b['service']['options'], fn ($o) => $o['key'] === $b['option']))[0] ?? $b['service']['options'][0];
@endphp

<x-layouts.market :title="__('market.booking.title')" active="services">
    <div class="mx-auto max-w-3xl">
        <section class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
            <p class="text-sm text-gray-500">{{ __('market.booking.number') }}</p>
            <h1 class="text-2xl font-bold tracking-wide text-gray-900">{{ Display::digits($b['number']) }}</h1>
            <p class="mt-1 text-gray-700">{{ $b['service']['icon'] }} {{ C::t($b['service']['name']) }} · {{ C::t($option) }} × {{ Display::number($b['quantity']) }}</p>

            <ol class="mt-6 grid grid-cols-5 gap-1" aria-label="{{ __('market.booking.steps_label') }}">
                @foreach (S::STEPS as $i => $s)
                    <li class="flex flex-col items-center text-center">
                        <span @class(['grid h-9 w-9 place-items-center rounded-full text-sm font-bold', 'bg-teal-600 text-white' => $i <= $at, 'bg-gray-200 text-gray-500' => $i > $at])>{{ $i < $at ? '✔' : Display::number($i + 1) }}</span>
                        <span @class(['mt-1.5 text-xs leading-tight', 'font-semibold text-teal-700' => $i === $at, 'text-gray-600' => $i !== $at])>{{ __('market.booking.steps.'.$s) }}</span>
                    </li>
                @endforeach
            </ol>
            <p class="mt-4 rounded-lg bg-teal-50 px-3 py-2 text-sm text-teal-900">{{ str_replace(':minutes', Display::number(S::CONFIRM_MINUTES), __('market.booking.now.'.$b['step'])) }}</p>
        </section>

        <section class="mt-5 grid gap-5 sm:grid-cols-2">
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('market.services.provider') }}</h2>
                <a href="{{ route('services.provider', $b['provider']['slug']) }}" class="mt-2 flex items-center gap-3">
                    <span class="grid h-11 w-11 place-items-center rounded-full bg-teal-50 text-2xl" aria-hidden="true">{{ $b['provider']['icon'] }}</span>
                    <span class="font-medium text-gray-900 hover:text-teal-700">{{ C::t($b['provider']['name']) }}</span>
                </a>
                <div class="mt-2">@include('site.partials.provider-badges', ['provider' => $b['provider']])</div>
                <p class="mt-3 text-sm text-gray-600">{{ in_array($b['step'], ['requested'], true) ? __('market.booking.number_hidden') : __('market.booking.number_shown') }}</p>
            </div>
            <div class="rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
                <h2 class="font-semibold text-gray-900">{{ __('market.booking.details') }}</h2>
                <dl class="mt-2 space-y-1.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('market.book.fields.date') }}</dt><dd class="text-right font-medium text-gray-900">{{ Display::digits($b['date']) }}, {{ __('market.slots.'.$b['slot']) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('market.book.fields.area') }}</dt><dd class="text-right font-medium text-gray-900">{{ $b['area'] }}</dd></div>
                    @if ($b['visit_charge'] > 0)
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('market.services.visit_charge') }}</dt><dd class="text-right font-medium text-gray-900">৳{{ Display::number(number_format($b['visit_charge'])) }}</dd></div>
                    @else
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ __('market.booking.unit_price') }}</dt><dd class="text-right font-medium text-gray-900">৳{{ Display::number(number_format($b['unit_price'])) }} × {{ Display::number($b['quantity']) }}</dd></div>
                        <div class="flex justify-between gap-3 border-t border-gray-100 pt-1.5"><dt class="font-semibold text-gray-900">{{ __('market.booking.estimate') }}</dt><dd class="text-right font-bold text-teal-700">৳{{ Display::number(number_format($b['estimate'])) }}</dd></div>
                    @endif
                </dl>
                <p class="mt-2 text-xs text-gray-500">{{ __('market.booking.price_locked') }}</p>
            </div>
        </section>

        <section class="mt-5 flex flex-col gap-3 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-gray-700">{{ __('market.booking.cancel_note') }}</p>
            <div class="flex gap-2">
                <button type="button" class="inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">{{ __('market.booking.change_provider') }}</button>
                <button type="button" class="inline-flex h-10 items-center justify-center whitespace-nowrap rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">{{ __('market.booking.cancel') }}</button>
            </div>
        </section>
    </div>
</x-layouts.market>
