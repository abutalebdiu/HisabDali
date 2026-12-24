{{-- M50.05 A kind word by SMS about dues (/panel/flat_notices/dues). Needs what DuesReminderController::index() gives. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $w = fn (string $k, array $v = []) => __('flat_notices.dues.'.$k, $v); $can = $on && in_array(null, $blocks, true); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    @include('flat_notices::partials.nav', ['at' => 'dues'])
    @foreach (['pick', 'pick.*'] as $f)@error($f)<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $message }}</p>@enderror @endforeach
    @if ($on && ! $open)<p class="mb-3 max-w-2xl rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('flat_notices.sms.closed') }}</p>@endif
    @if ($rows->isEmpty())<p class="card max-w-2xl text-gray-600">{{ $w('none') }}</p>
    @else
        <form method="POST" action="{{ route('panel.flat_notices.dues.send') }}" class="max-w-2xl" novalidate>@csrf
            <ul class="card divide-y divide-gray-100 !p-0 text-sm">@foreach ($rows as $id => $r)
                <li><label class="flex items-start gap-3 px-4 py-3">@if ($on)<input type="checkbox" name="pick[]" value="{{ $id }}" class="mt-0.5 h-6 w-6 shrink-0 rounded border-gray-300 text-emerald-600" @disabled($blocks[$id] !== null)>@endif<span class="min-w-0 flex-1"><span class="block font-medium">{{ implode(', ', $r->flats) }} · {{ $r->party->name }}</span><span class="block text-gray-600">{{ $w('since', ['date' => Display::date(Carbon::parse($r->since))]) }}</span>@if ($on && $blocks[$id])<span class="block text-xs text-gray-600">{{ __('flat_notices.sms.blocks.'.$blocks[$id]) }}</span>@endif</span><strong class="shrink-0 tabular-nums">{{ Money::show($r->owed) }}</strong></label></li>
            @endforeach</ul>
            @if ($can)<button type="submit" class="btn-primary mt-3 w-full sm:w-auto">{{ __('flat_notices.sms.look') }}</button>@elseif ($on)<p class="mt-3 text-sm text-amber-800">{{ __('flat_notices.sms.nobody') }}</p>@endif
        </form>
    @endif
    <form method="POST" action="{{ route('panel.flat_notices.dues.settings') }}" class="card mt-5 max-w-2xl space-y-3">@csrf
        <h2 class="font-semibold">{{ $w('settings') }}</h2>
        <x-form.checkbox name="dues_sms" :label="$w('on')" :checked="$on" :help="$w('on_help')" />
        <x-form.checkbox name="dues_monthly" :label="$w('monthly')" :checked="$monthly" :help="$w('monthly_help', ['day' => Display::number($day)])" />
        <button type="submit" class="btn-secondary">{{ __('ui.save') }}</button>
    </form>
</x-layouts.panel>
