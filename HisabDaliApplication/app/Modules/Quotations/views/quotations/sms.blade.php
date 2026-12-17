{{--
    M12.07 Send by SMS: the text (the user may change it), the mobile, how
    many SMS it takes and the business's SMS balance (BusinessSms::preview).
    Nothing is sent until the user presses Send; the SMS is charged to the
    business's own SMS balance. Written by hand.
--}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('quotations.send.sms_title', ['number' => $quotation->displayNumber()])">
    <a href="{{ route('panel.quotations.show', $quotation) }}" class="btn-link !px-0">← {{ $quotation->displayNumber() }}</a>
    <h1 class="text-xl sm:text-2xl font-semibold mt-1 mb-4">{{ __('quotations.send.sms_title', ['number' => $quotation->displayNumber()]) }}</h1>

    <div class="max-w-2xl space-y-4">
        <section class="card grid grid-cols-3 gap-3 text-sm">
            <div><p class="text-gray-500">{{ __('quotations.send.segments') }}</p><p class="font-semibold">{{ Display::number($preview['segments']) }}</p></div>
            <div><p class="text-gray-500">{{ __('quotations.send.balance') }}</p><p class="font-semibold">{{ Display::number($preview['balance']) }}</p></div>
            <div>
                <p class="text-gray-500">{{ __('quotations.send.enough') }}</p>
                <p @class(['font-semibold', 'text-emerald-700' => $preview['enough'], 'text-red-700' => ! $preview['enough']])>{{ $preview['enough'] ? __('ui.yes') : __('ui.no') }}</p>
            </div>
            @unless ($preview['enough'])
                <p class="col-span-3 text-sm text-red-700">{{ __('quotations.send.sms_failed.no_balance') }}</p>
            @endunless
        </section>

        <div class="flex gap-2 text-sm">
            <a href="{{ route('panel.quotations.sms', [$quotation, 'link' => 1]) }}" @class(['btn-link', 'font-semibold' => $withLink])>{{ __('quotations.send.with_link') }}</a>
            <a href="{{ route('panel.quotations.sms', [$quotation, 'link' => 0]) }}" @class(['btn-link', 'font-semibold' => ! $withLink])>{{ __('quotations.send.without_link') }}</a>
        </div>

        <form method="POST" action="{{ route('panel.quotations.sms_send', $quotation) }}" class="card space-y-3" novalidate>
            @csrf
            <x-form.mobile name="mobile" :label="__('quotations.send.mobile')" :value="$mobile" required />
            <x-form.textarea name="text" :label="__('quotations.send.text')" :value="$text" maxlength="{{ $max }}" rows="5" required :help="__('quotations.send.text_help')" />
            <div class="flex flex-wrap gap-2 items-center">
                <button type="submit" class="btn-primary">{{ __('quotations.send.sms_send') }}</button>
                <a href="{{ route('panel.quotations.show', $quotation) }}" class="btn-link">{{ __('ui.cancel') }}</a>
            </div>
            <p class="help">{{ __('quotations.send.sms_cost_help') }}</p>
        </form>
    </div>
</x-layouts.panel>
