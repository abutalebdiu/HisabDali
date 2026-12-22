{{-- M18.07 One remit to read: confirmed, taken back, or a draft for one who may not change it. Needs $remit, $sums, $whyNotBack. Added by hand (batch 16). --}}
@php use App\Modules\CodRemits\Models\CodRemit; use App\Modules\CodRemits\Support\CodRemitSettings; use App\Modules\Ledger\Support\Money; use App\Support\Display; [$least, $most] = (array) CodRemitSettings::get('reason'); @endphp
<x-layouts.panel :title="$remit->number">
    <a href="{{ route('panel.cod_remits.index', ['tab' => 'remits']) }}" class="btn-link !px-0">← {{ __('cod_remit.title') }}</a>
    <div class="mt-2 mb-4 flex flex-wrap items-center gap-2">
        <h1 class="flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl">{{ $remit->holderText() }} <span class="font-mono text-base text-gray-500">{{ $remit->number }}</span> @include('cod_remits::panel._state')</h1>
        <a href="{{ route('panel.cod_remits.print', $remit) }}" target="_blank" class="btn-secondary ml-auto">{{ __('cod_remit.print') }}</a>
        <a href="{{ route('panel.cod_remits.csv', $remit) }}" class="btn-secondary">CSV</a>
    </div>
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="card overflow-x-auto p-0 lg:col-span-2">@include('cod_remits::panel._lines')</div>
        <aside class="space-y-4 text-sm">
            <section class="card">@include('cod_remits::panel._sums')</section>
            <section class="card space-y-1">
                <p>{{ Display::date($remit->remitted_on) }} · {{ $remit->account?->optionLabel() }}</p>
                @if ($remit->reference)<p>{{ __('cod_remit.fields.reference') }}: <span class="font-mono">{{ $remit->reference }}</span></p>@endif
                @if ($remit->note)<p class="break-words text-gray-600">{{ $remit->note }}</p>@endif
                @if ($remit->chargeVoucher)<p class="text-gray-600">{{ __('cod_remit.sums.charge') }}: {{ $remit->chargeVoucher->number }}</p>@endif
                @if ($remit->extraVoucher)<p class="text-gray-600">{{ __('cod_remit.sums.extra') }}: {{ $remit->extraVoucher->number }}</p>@endif
                @if ($remit->confirmer)<p class="text-gray-600">{{ __('cod_remit.confirmed_by', ['name' => $remit->confirmer->name]) }}</p>@endif
                @if ($remit->taken_back_why)<p class="text-rose-700">{{ __('cod_remit.taken_back', ['why' => $remit->taken_back_why]) }}</p>@endif
            </section>
            @if ($remit->state === CodRemit::CONFIRMED)
                @allowed('commerce.seller.remit.confirm')
                <details class="card" @error('why') open @enderror>
                    <summary class="btn-link !px-0 cursor-pointer">{{ __('cod_remit.take_back') }}</summary>
                    @if ($whyNotBack !== null)
                        <p class="mt-2 text-amber-800">{{ __('cod_remit.errors.'.$whyNotBack['reason'], $whyNotBack['values']) }}</p>
                    @else
                        <p class="mt-2 text-gray-600">{{ __('cod_remit.take_back_help') }}</p>
                        <form method="POST" action="{{ route('panel.cod_remits.take_back', $remit) }}" class="mt-2 space-y-2" novalidate>
                            @csrf
                            <x-form.text name="why" :label="__('cod_remit.fields.why')" :minlength="$least" :maxlength="$most" required />
                            <button type="submit" class="btn-danger">{{ __('cod_remit.take_back') }}</button>
                        </form>
                    @endif
                </details>
                @endallowed
            @endif
        </aside>
    </div>
    @include('cod_remits::panel._left_out')
</x-layouts.panel>
