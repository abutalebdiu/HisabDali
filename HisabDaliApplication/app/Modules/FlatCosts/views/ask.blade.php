{{-- M50.04 Money from the flats, for a big repair or something else (/panel/flat_costs/ask). Needs what FlatAskController gives; $plan null = the form, else what each flat would be asked for. Added by hand (batch 31). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; use Illuminate\Support\Carbon; $w = fn (string $k, array $v = []) => __('flat_costs.'.$k, $v); $f = fn (string $k) => $w('fields.'.$k); @endphp
<x-layouts.panel :title="$w('ask.title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('ask.title') }}</h1>
    <p class="mb-3 mt-1 max-w-2xl text-sm text-gray-600">{{ $w('ask.intro') }}</p>
    @include('flat_costs::partials.nav', ['at' => 'ask'])
    @if ($plan !== null)
        <form method="POST" action="{{ route('panel.flat_costs.ask.store') }}" class="card max-w-2xl space-y-3 text-sm" novalidate>@csrf<input type="hidden" name="yes" value="1">
            @foreach (['form_key', 'title', 'way', 'day', 'fund_id', 'work_id'] as $k)<input type="hidden" name="{{ $k }}" value="{{ $data[$k] ?? '' }}">@endforeach<input type="hidden" name="amount" value="{{ Money::toTaka($data['paisa']) }}">
            @foreach ($data['leave_out'] ?? [] as $id)<input type="hidden" name="leave_out[]" value="{{ $id }}">@endforeach
            <p class="text-base font-semibold">{{ $data['title'] }}</p>
            <p>{{ $w('ask.look', ['n' => Display::number(count($plan['rows'])), 'sum' => Money::show($plan['sum']), 'day' => Display::date(Carbon::parse($data['day'])), 'fund' => $fundName]) }}</p>
            <ul class="divide-y divide-gray-100">@foreach ($plan['rows'] as $r)<li class="flex justify-between gap-3 py-2"><span>{{ $r['flat']->label() }}</span><span class="font-medium tabular-nums">{{ Money::show($r['paisa']) }}</span></li>@endforeach</ul>
            <p class="flex flex-wrap gap-2"><button type="submit" class="btn-primary">{{ $w('ask.yes') }}</button><a href="{{ route('panel.flat_costs.ask', array_filter(['work' => $data['work_id'] ?? null])) }}" class="btn-secondary">{{ $w('ask.back') }}</a></p>
        </form>
    @elseif ($flats->isEmpty())<p class="card max-w-2xl text-gray-700">{{ $w('ask.no_flats') }} <a href="{{ route('panel.flats.index') }}" class="underline">{{ $w('ask.to_flats') }}</a></p>
    @else
        <form method="POST" action="{{ route('panel.flat_costs.ask.store') }}" class="card max-w-2xl space-y-4" novalidate>@csrf<input type="hidden" name="form_key" value="{{ $key }}">
            @foreach (['form', 'form_key', 'leave_out'] as $box)@error($box)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
            @if ($works !== [])<x-form.select name="work_id" :label="$f('ask_work')" :options="$works" :value="$work?->getKey()" />@endif
            <x-form.text name="title" :label="$f('title')" :value="$work === null ? null : mb_substr($work->name, 0, 90)" maxlength="100" :help="$w('help.title')" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.number name="amount" :label="$f('total')" :help="$w('help.total')" class="text-lg" required />
                <x-form.date name="day" :label="$f('ask_day')" :value="$today" required />
            </div>
            <x-form.select name="way" :label="$f('way')" value="equal" :options="['equal' => $w('ways.equal'), 'size' => $w('ways.size')]" :help="$sizes ? null : $w('help.no_sizes')" required />
            @if ($funds !== [])<x-form.select name="fund_id" :label="$f('ask_fund')" :options="$funds" :value="$fund" :help="$w('help.fund')" />@endif
            <details><summary class="cursor-pointer text-sm underline">{{ $f('leave_out') }}</summary><div class="mt-2 grid gap-2 sm:grid-cols-3">@foreach ($flats as $flat)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="leave_out[]" value="{{ $flat->getKey() }}" class="h-6 w-6 rounded border-gray-300 text-emerald-600" @checked(in_array((string) $flat->getKey(), (array) old('leave_out', []), true))> {{ $flat->label() }}</label>@endforeach</div></details>
            <button type="submit" class="btn-primary w-full sm:w-auto">{{ $w('ask.button') }}</button>
        </form>
    @endif
</x-layouts.panel>
