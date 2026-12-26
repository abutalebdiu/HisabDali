{{-- M57.01 The end of a flock: what is still in the book has to be said. Added by hand (batch 35). Needs $batch, $heads, $mayTrade, $sellUrl, $wait, $dealers, $today. --}}
@php use App\Modules\LivestockBooks\Support\Waiting; use App\Support\Display; $w = fn (string $k, array $v = []) => __('poultry_flocks.'.$k, $v); @endphp
<x-layouts.panel :title="$w('finish.title')">
    <a href="{{ route('panel.poultry_flocks.show', $batch) }}" class="btn-link !px-0">← {{ $batch->unit->asset->name }}: {{ $batch->operation->title }}</a>
    <h1 class="mt-1 text-xl font-semibold sm:text-2xl">{{ $w('finish.title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('finish.intro') }}</p>
    <form method="POST" action="{{ route('panel.poultry_flocks.close', $batch) }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        @foreach (['form', 'batch', 'lines', 'what'] as $f)@error($f)<p class="error" role="alert">{{ $message }}</p>@enderror @endforeach
        @if ($heads->alive > 0)
            <p class="font-medium text-amber-900">{{ $w('finish.left', ['n' => Display::number($heads->alive)]) }}</p>
            @if ($mayTrade)<a href="{{ $sellUrl }}" class="btn-primary">{{ $w('finish.sell_first') }}</a>@endif
            <div class="grid gap-4 sm:grid-cols-3">
                @if ($mayTrade)<x-form.number name="home" :label="$w('fields.home')" :decimals="0" /><x-form.number name="given" :label="$w('fields.given')" :decimals="0" />@endif
                <x-form.number name="dead" :label="$w('fields.dead_left')" :decimals="0" />
            </div>
            @if ($mayTrade && ($wait !== [] || $errors->has('wait_ok') || $errors->has('wait_reason')))
                <div class="space-y-2 rounded-lg border border-red-300 p-3 text-sm">
                    @if ($wait !== [])<p class="text-red-800">{{ $w('finish.wait', ['who' => Waiting::text($wait)]) }}</p>@endif
                    <label class="flex items-start gap-2"><input type="checkbox" name="wait_ok" value="1" class="mt-0.5 h-5 w-5" @checked(old('wait_ok'))> {{ $w('fields.wait_ok') }}</label>
                    @error('wait_ok')<p class="error">{{ $message }}</p>@enderror
                    <x-form.text name="wait_reason" :label="$w('fields.wait_reason')" maxlength="200" />
                </div>
            @endif
            <x-form.text name="left_reason" :label="$w('fields.left_reason')" :help="$w('finish.reason_help')" maxlength="200" />
        @else<p class="font-medium text-emerald-800">{{ $w('finish.none_left') }}</p>@endif
        <div class="sm:w-1/2"><x-form.date name="on" :label="$w('fields.on')" :value="$today" :max="$today" required /></div>
        @if ($dealers)<p class="help">{{ $w('finish.dues') }} <a href="{{ $dealers }}" class="underline">{{ $w('do.dealer') }}</a></p>@endif
        <button type="submit" class="btn-secondary">{{ $w('finish.button') }}</button>
    </form>
</x-layouts.panel>
