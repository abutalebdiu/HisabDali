{{-- M81.16 Pick a free day of the provider for a visit of a contract, or for a free call-out ($visit null). Needs $c, $visit, $days (day => slots), $from, $formKey. Added by hand (batch 48). --}}
@php use App\Modules\ServiceBookings\Support\BookingWords as W; use App\Modules\ServiceCatalog\Support\Slots; use App\Modules\ServicePlans\Support\ContractVisits; use App\Support\Display; $v = fn (string $key, array $fill = []) => __('service_contracts.visit.'.$key, $fill); @endphp
<x-layouts.market :title="$v('title')" active="services" :sample="false">
    <div class="mx-auto max-w-3xl">
        <nav class="text-sm text-gray-500"><a href="{{ route('account.service_contracts.show', $c->number) }}" class="hover:text-teal-700">← {{ $c->planName() }}</a></nav>
        <h1 class="mt-2 text-2xl font-bold text-gray-900">{{ $v('title') }}</h1>
        <p class="mt-1 text-sm text-gray-600">@if ($visit){{ __('service_contracts.show.visit_no', ['n' => Display::number($visit->no)]) }} · {{ ContractVisits::month($visit->due_month) }}. @else{{ __('service_contracts.show.callouts_left', ['n' => Display::number($c->calloutsLeft())]) }} @endif{{ $v('intro', ['provider' => $c->provider_name]) }}</p>
        @foreach (array_unique($errors->all()) as $message)<p class="mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800" role="alert">{{ $message }}</p>@endforeach
        @if ($days === [])<p class="mt-5 rounded-2xl border border-dashed border-gray-300 bg-white p-6 text-center text-gray-700">{{ $v('none') }}</p>
        @else
            <form method="POST" action="{{ route('account.service_contracts.book', $c->number) }}" class="mt-5 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm" novalidate>
                @csrf
                @if ($visit)<input type="hidden" name="visit" value="{{ $visit->getKey() }}">@endif<input type="hidden" name="form_key" value="{{ $formKey }}">
                <div class="max-h-[28rem] space-y-4 overflow-y-auto">
                    @foreach ($days as $day => $slots)
                        <fieldset><legend class="text-sm font-semibold text-gray-900">{{ W::day($day) }}</legend>
                            <div class="mt-2 flex flex-wrap gap-2">@foreach ($slots as $slot)<label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border border-gray-300 px-4 py-2 text-sm has-[:checked]:border-teal-600 has-[:checked]:bg-teal-50"><input type="radio" name="when" value="{{ $day.'|'.$slot }}" @checked(old('when') === $day.'|'.$slot) class="h-4 w-4 accent-teal-600"> {{ Slots::label($slot) }}</label>@endforeach</div></fieldset>
                    @endforeach
                </div>
                <div class="mt-5"><x-form.textarea name="words" :label="$v('words')" maxlength="300" /></div>
                <button type="submit" class="mt-4 inline-flex h-12 w-full items-center justify-center rounded-xl bg-teal-600 px-6 font-semibold text-white hover:bg-teal-700 sm:w-auto">{{ $v('book') }}</button>
            </form>
        @endif
    </div>
</x-layouts.market>
