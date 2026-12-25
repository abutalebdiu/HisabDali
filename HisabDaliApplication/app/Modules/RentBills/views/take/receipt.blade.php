{{-- M55.03 One receipt: for what, papers, words to copy, SMS, taking back. Needs what TakeController::receipt gives. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\RentBills\Support\Taking; use App\Support\Display; $live = $voucher->isPosted(); $rows = array_filter(['number' => Display::digits((string) $voucher->number), 'from' => $voucher->party?->name, 'unit' => $tenancy->unit->fullLabel(), 'for' => $for, 'where' => $voucher->lines->first()?->account?->label(), 'words' => $voucher->notes]); @endphp
<x-layouts.panel :title="__('rent_bills.receipt.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('rent_bills.receipt.title') }}</h1>
    @include('rent_bills::partials.nav', ['at' => 'receipts'])
    @error('reason')<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror
    <div class="max-w-2xl space-y-4">
        @unless ($live)<p class="alert-error">{{ __('rent_bills.receipt.gone') }}</p>@endunless
        <section class="card text-sm"><p class="text-2xl font-semibold tabular-nums">{{ SheetList::sum((int) $voucher->total_paisa) }}</p><p class="text-gray-600">{{ SheetList::date(Taking::day($voucher)) }}</p>
            <dl class="mt-2 divide-y divide-gray-100">@foreach ($rows as $k => $v)<div class="flex justify-between gap-3 py-2"><dt class="text-gray-600">{{ __('rent_bills.receipt.'.$k) }}</dt><dd class="min-w-0 break-words text-right">{{ $v }}</dd></div>@endforeach</dl>
            @if ($live)<p class="mt-2 font-medium">{{ Taking::left($after) }}</p>@endif</section>
        @if ($live)
            <p class="flex flex-wrap gap-2">@foreach (['thermal80', 'a5'] as $size)<a href="{{ route('panel.rent_bills.receipt.print', [$voucher, 'paper' => $size]) }}" @class(['btn-primary' => $loop->first, 'btn-secondary' => ! $loop->first])>{{ __('rent_bills.receipt.print') }} ({{ __('rent_bills.papers.'.$size) }})</a>@endforeach @if ($sms && $may['bill_record'])<a href="{{ route('panel.rent_bills.receipt.sms', $voucher) }}" class="btn-secondary">{{ __('rent_bills.receipt.sms') }}</a>@endif</p>
            <p class="help">{{ __('rent_bills.receipt.copy') }} {{ __('rent_bills.receipt.law') }}</p>
            <section class="card">@include('coop_savings::partials.copy', ['text' => $text, 'id' => 'receipt_text'])</section>
            @if ($may['bill_manage'])@include('coop_savings::partials.undo', ['action' => route('panel.rent_bills.receipt.undo', $voucher), 'title' => __('rent_bills.receipt.undo'), 'id' => 'receipt'])@endif
        @endif
        <p class="text-sm"><a href="{{ route('panel.rent_dues.show', $tenancy) }}" class="underline">{{ __('rent_bills.show.account') }}</a></p>
    </div>
</x-layouts.panel>
