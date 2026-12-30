{{-- M85.02 The end of a cycle: what is still in the account has to be said. Added by hand (batch 47). Needs $batch, $heads, $maySell, $today. --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('fish_cycles.'.$k, $v); @endphp
<x-layouts.panel :title="$w('finish.title')">
    <a href="{{ route('panel.fish_cycles.show', $batch) }}" class="btn-link !px-0">← {{ \App\Modules\FishCycles\Support\Cycles::name($batch) }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $w('finish.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('finish.intro') }}</p>
    <form method="POST" action="{{ route('panel.fish_cycles.close', $batch) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        @foreach (['form', 'batch'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($heads->alive > 0)
            <p class="font-medium text-amber-900">{{ $w('finish.left', ['n' => Display::quantity($heads->alive)]) }}</p>
            @if ($maySell && Route::has('panel.fish_sales.create'))<a href="{{ route('panel.fish_sales.create') }}" class="btn-primary">{{ $w('finish.sell_first') }}</a>@endif
            <x-form.number name="dead" :label="$w('fields.dead')" :decimals="0" />
            <x-form.text name="left_reason" :label="$w('fields.left_reason')" :help="$w('finish.reason_help')" maxlength="200" />
        @else<p class="font-medium text-emerald-800">{{ $w('finish.none_left') }}</p>@endif
        <div class="sm:w-1/2"><x-form.date name="on" :label="$w('fields.on')" :value="$today" :max="$today" required /></div>
        <button type="submit" class="btn-secondary">{{ $w('finish.button') }}</button>
    </form>
</x-layouts.panel>
