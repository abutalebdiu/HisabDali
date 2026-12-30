{{-- M07.03 One advance, or money of one that came back, with the way to take it back (FR-M07.03-11). Written by hand (batch 50). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $name = (string) $voucher->party?->name; @endphp

<x-layouts.panel :title="__($given ? 'wage_advances.show_given' : 'wage_advances.show_back', ['name' => $name])">
    <a href="{{ route('panel.wage_advances.index') }}" class="btn-link !px-0">← {{ __('wage_advances.title') }}</a>
    <div class="grid gap-4 lg:grid-cols-3 mt-2">
        <section class="card lg:col-span-2">
            <div class="flex items-start justify-between gap-3">
                <div><h1 class="text-xl sm:text-2xl font-semibold">{{ __($given ? 'wage_advances.show_given' : 'wage_advances.show_back', ['name' => $name]) }}</h1>
                    <p class="text-sm text-gray-600">{{ $voucher->number }} · {{ Display::date($voucher->voucher_date) }} · {{ $voucher->lines->first()?->account?->optionLabel() }}</p></div>
                @unless ($voucher->isPosted())<span class="rounded-full bg-gray-200 text-gray-700 px-2 py-0.5 text-xs">{{ __('wage_payments.reversed_badge') }}</span>@endunless
            </div>
            <p @class(['text-3xl font-bold mt-4', 'text-emerald-700' => $voucher->isPosted(), 'text-gray-400 line-through' => ! $voucher->isPosted()])>{{ Money::show((int) $voucher->total_paisa) }}</p>
            @if ($voucher->notes)<p class="mt-3 text-sm"><span class="text-gray-500">{{ __('wage_advances.fields.notes') }}:</span> {{ $voucher->notes }}</p>@endif
            @if (! $voucher->isPosted())<p class="mt-3 text-sm"><span class="text-gray-500">{{ __('attendance.fields.reason') }}:</span> {{ $voucher->reversal_reason }}</p>@endif
            <p class="mt-3 text-xs text-gray-500">{{ __('wage_payments.written_by', ['name' => $voucher->creator?->name ?? '—']) }}</p>
        </section>
        <aside class="space-y-4">
            @if ($worker)<a href="{{ route('panel.workers.show', $worker) }}" class="btn-secondary w-full justify-center">{{ __('wage_payments.open_worker') }}</a>@endif
            @if ($voucher->isPosted())
                @allowed('agri.labor.advance.reverse')
                <section class="card">
                    <h2 class="font-semibold">{{ __('wage_advances.reverse_title') }}</h2>
                    <p class="help !mt-0 mb-3">{{ __($given ? 'wage_advances.reverse_confirm' : 'wage_advances.reverse_back_confirm', ['name' => $name, 'amount' => Money::show((int) $voucher->total_paisa)]) }}</p>
                    <form method="POST" action="{{ route('panel.wage_advances.reverse', $voucher) }}" class="space-y-3" novalidate>
                        @csrf
                        <x-form.textarea name="reason" :label="__('attendance.fields.reason')" rows="2" maxlength="250" required />
                        <button type="submit" class="btn-danger w-full justify-center">{{ __('wage_payments.reverse_button') }}</button>
                    </form>
                </section>
                @endallowed
            @endif
        </aside>
    </div>
</x-layouts.panel>
