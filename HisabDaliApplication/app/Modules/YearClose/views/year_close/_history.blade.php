{{-- M13.20 One closing in the history. Needs $row (YearClose). Added by hand (batch 21). --}}
@php use App\Support\Display; $at = fn ($d) => Display::date($d->timezone('Asia/Dhaka')); @endphp
<li class="border-t border-gray-100 py-2 text-sm first:border-t-0">
    <span class="flex flex-wrap items-center justify-between gap-2"><span class="font-medium">{{ __('year_close.year', ['year' => Display::digits($row->name)]) }}</span>@include('year_close::year_close._state', ['state' => $row->state])</span>
    <span class="block text-gray-600">{{ $row->closer ? __('year_close.closed_by', ['date' => $at($row->closed_at), 'name' => $row->closer->name]) : __('year_close.closed_on', ['date' => $at($row->closed_at)]) }} · @include('year_close::year_close._profit', ['paisa' => $row->profit_paisa])</span>
    @if (filled($row->note))<span class="block text-gray-600">{{ __('year_close.history.note', ['note' => $row->note]) }}</span>@endif
    @if ($row->reopened_at)
        <span class="block text-gray-600">{{ $row->reopener ? __('year_close.history.reopened', ['date' => $at($row->reopened_at), 'name' => $row->reopener->name]) : __('year_close.history.reopened_on', ['date' => $at($row->reopened_at)]) }}</span>
        <span class="block text-gray-600">{{ __('year_close.history.reason', ['reason' => $row->reopen_reason]) }}</span>
    @endif
</li>
