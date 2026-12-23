{{-- M79.11 What stands in the way of a no-dues paper. Needs $open. Added by hand (batch 26). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; @endphp
<div @class(['card mb-4 max-w-3xl space-y-1 text-sm', 'text-amber-900' => $open['owes'] > 0 || $open['things'] > 0])>
    @if ($open['owes'] > 0)<p>{{ __('staff_certificates.open.owes', ['amount' => Money::show($open['owes'])]) }}</p>@endif
    @if ($open['things'] > 0)<p>{{ __('staff_certificates.open.things', ['count' => Display::number($open['things'])]) }}</p>@endif
    @if ($open['owes'] === 0 && $open['things'] === 0)<p>{{ __('staff_certificates.open.fine') }}</p>@endif
    @if ($open['owed'] > 0)<p>{{ __('staff_certificates.open.owed', ['amount' => Money::show($open['owed'])]) }}</p>@endif
</div>
