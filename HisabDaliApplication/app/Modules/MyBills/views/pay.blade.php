{{-- M56.01 "Paid": sum, day, where from. Needs $run, $sum, $places, $place, $today. Added by hand (batch 34). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('my_bills.pay.title', ['name' => $run->name])">
    <p class="mb-2 text-sm"><a href="{{ route('panel.my_bills.index') }}" class="btn-link !px-0">← {{ __('my_bills.title') }}</a></p>
    <h1 class="text-xl font-semibold sm:text-2xl">{{ __('my_bills.pay.title', ['name' => $run->name]) }}</h1><p class="mb-4 text-sm text-gray-600">{{ __('my_bills.due', ['day' => Display::date($run->last_date)]) }}</p>
    @foreach (['form', 'party_id'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    <form method="POST" action="{{ route('panel.my_bills.runs.pay.store', $run) }}" enctype="multipart/form-data" class="card max-w-2xl space-y-4" novalidate>@csrf
        <div class="grid gap-4 sm:grid-cols-2"><x-form.number name="amount" :label="__('my_bills.pay.amount')" :value="$sum" required :decimals="2" /><x-form.date name="paid_on" :label="__('my_bills.pay.paid_on')" :value="$today" required />
            <x-form.select name="payment_account_id" :label="__('my_bills.pay.payment_account_id')" :value="$place" required :options="$places" /></div>
        @include('documents::partials.photo_field', ['type' => 'bill_run'])
        <button type="submit" class="btn-primary">{{ __('my_bills.pay.save') }}</button><p class="help">{{ __('my_bills.pay.help') }}</p>
    </form>
</x-layouts.panel>
