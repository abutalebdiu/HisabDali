{{-- M50.02 In one line how a flat stands. Needs $state of Charges::state(). Added by hand (batch 31). --}}
@php use App\Modules\CoopSavings\Support\SheetList; @endphp
@if ($state['owed'] > 0)<span class="text-amber-800">{{ __('flat_charges.state.owed', ['sum' => SheetList::sum($state['owed']), 'date' => SheetList::date($state['since'])]) }}</span>
@elseif ($state['ahead'] > 0)<span class="text-emerald-800">{{ __('flat_charges.state.ahead_sum', ['sum' => SheetList::sum($state['ahead'])]) }}</span>
@elseif ($state['due'] > 0)<span class="text-emerald-800">{{ __('flat_charges.state.clear') }}</span>
@else<span class="text-gray-500">{{ __('flat_charges.flat.none_open') }}</span>@endif
