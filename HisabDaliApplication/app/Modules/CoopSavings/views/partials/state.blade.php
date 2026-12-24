{{-- M49.02 In one line how a member stands. Needs $state (of Savings::states, or null). Added by hand (batch 30). --}}
@php use App\Modules\CoopSavings\Support\SheetList; @endphp
@if ($state === null || ($state['now'] === null && $state['owed'] === 0))<span class="text-gray-500">{{ __('coop_savings.no_rate') }}</span>
@elseif ($state['owed'] > 0)<span class="text-amber-800">{{ __('coop_savings.state.owed', ['sum' => SheetList::sum($state['owed']), 'date' => SheetList::date($state['unpaid'][0]['day'])]) }}</span>
@elseif ($state['ahead'] > 0 && $state['paid_until'])<span class="text-emerald-800">{{ __('coop_savings.state.ahead', ['date' => SheetList::date($state['paid_until'])]) }}</span>
@else<span class="text-emerald-800">{{ __('coop_savings.state.clear') }}</span>@endif
