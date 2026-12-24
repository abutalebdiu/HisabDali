{{-- M49.05 Step 5: who agreed and when, then it is written in the books. Needs what ProfitController::agree gives. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $w = fn (string $k, array $v = []) => __('coop_profit.agree.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    @include('coop_profit::partials.steps', ['at' => 'agree'])
    <h2 class="text-lg font-semibold">{{ $w('title') }}</h2><p class="mb-3 max-w-2xl text-sm text-gray-700">{{ $w('help') }}</p>
    <section class="card mb-4 max-w-2xl">@include('coop_profit::partials.sums')<p class="mt-2 text-sm font-medium">{{ $w('people', ['n' => Display::number($people), 'sum' => Money::show($sums['members'])]) }}</p></section>
    <form method="POST" action="{{ route('panel.coop_profit.book', $year['starts_on']) }}" class="card max-w-2xl space-y-3" novalidate>@csrf<input type="hidden" name="seal" value="{{ $seal }}">
        <x-form.date name="day" :label="__('coop_profit.fields.day')" :value="$today" :help="$w('day_help', ['date' => Display::date(Carbon::parse($year['ends_on']))])" required />
        @if ($meetings !== [])<x-form.select name="meeting_id" :label="$w('meeting')" :options="$meetings" />@endif
        <x-form.text name="words" :label="$w('words')" :help="$w('words_help')" maxlength="300" />
        <button type="submit" class="btn-primary">{{ $w('button') }}</button><p class="help">{{ $w('later') }}</p>
    </form>
</x-layouts.panel>
