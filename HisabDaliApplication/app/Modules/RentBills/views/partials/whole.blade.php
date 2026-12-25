{{-- M55.03 "Took the whole": one press for everything that is owed. Needs $tenancy, $due, $account (where it goes), $today. Added by hand (batch 34). --}}
@php use App\Modules\CoopSavings\Support\SheetList; use App\Modules\Ledger\Support\Money; @endphp
@if ($due > 0 && $account !== null)
    <form method="POST" action="{{ route('panel.rent_bills.take.store') }}">@csrf <input type="hidden" name="tenancy" value="{{ $tenancy->getKey() }}"><input type="hidden" name="sum" value="{{ Money::toTaka($due) }}"><input type="hidden" name="whole" value="1"><input type="hidden" name="day" value="{{ $today }}"><input type="hidden" name="account_id" value="{{ $account }}"><input type="hidden" name="form_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        <button type="submit" class="btn-primary">{{ __('rent_bills.index.whole', ['sum' => SheetList::sum($due)]) }}</button></form>
@endif
