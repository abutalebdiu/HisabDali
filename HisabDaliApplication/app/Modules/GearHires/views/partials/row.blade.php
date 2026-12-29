{{-- M68.05 One hire in a list. Needs $hire (party, operation, lines), $m (its figures). Added by hand (batch 41). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $late = $hire->lateDays(); @endphp
<li><a href="{{ route('panel.gear_hires.show', $hire) }}" class="flex items-start justify-between gap-3 px-4 py-3 hover:bg-gray-50">
    <span class="min-w-0"><span class="block font-medium">{{ $hire->customer() }}</span><span class="block text-sm text-gray-700">{{ $hire->things() }}</span>
        <span class="block text-sm text-gray-600">{{ Display::date($hire->out_on) }} → {{ Display::date($hire->back_on) }}</span><span class="block text-xs text-gray-500">{{ Display::digits($hire->code()) }}</span></span>
    <span class="flex shrink-0 flex-col items-end gap-1 text-right text-sm">@include('gear_hires::partials.state')
        @if ($late > 0)<span class="font-medium text-rose-700">{{ __('gear_hires.list.late', ['n' => Display::number($late)]) }}</span>@endif
        @if ($m['due'] > 0)<span class="font-medium">{{ __('gear_hires.list.left', ['sum' => Money::show($m['due'])]) }}</span>@endif
        @if ($m['over'] > 0)<span class="font-medium">{{ __('gear_hires.list.over', ['sum' => Money::show($m['over'])]) }}</span>@endif
        @if ($m['deposit'] > 0)<span class="text-xs text-gray-600">{{ __('gear_hires.list.deposit', ['sum' => Money::show($m['deposit'])]) }}</span>@endif</span></a></li>
