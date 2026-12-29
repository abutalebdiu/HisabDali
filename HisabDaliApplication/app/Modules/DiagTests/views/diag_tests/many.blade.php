{{-- M77.01 Many tests at once: lines are pasted, looked at, then saved (/panel/diag_tests/many). Needs $found (null at first), $lines, $kind. Added by hand (batch 45). --}}
@php use App\Modules\Ledger\Support\Money; use App\Support\Display; $good = collect($found)->whereIn('state', ['new', 'price'])->count(); $text = is_string(old('lines')) ? old('lines') : $lines; @endphp
<x-layouts.panel :title="__('diag_tests.many.title')">
    <h1 class="mb-3 text-xl font-semibold sm:text-2xl">{{ __('diag_tests.many.title') }}</h1>
    @if ($errors->has('form'))<p class="alert-error mb-3 max-w-2xl" role="alert">{{ $errors->first('form') }}</p>@endif
    @if ($found !== null)
        <section class="card mb-4 max-w-2xl"><h2 class="font-semibold">{{ __('diag_tests.many.look') }}</h2>
            @if ($found === [])<p class="mt-1 text-gray-600">{{ __('diag_tests.many.nothing') }}</p>@endif
            <ul class="mt-1 divide-y divide-gray-100 text-sm">@foreach ($found as $row)<li class="flex justify-between gap-3 py-1.5"><span class="min-w-0"><span class="block break-words">{{ $row['name'] }}</span><span @class(['block', 'text-red-700' => in_array($row['state'], ['bad', 'twice'], true), 'text-gray-600' => ! in_array($row['state'], ['bad', 'twice'], true)])>{{ __('diag_tests.many.state.'.$row['state']) }}</span></span><span class="shrink-0 tabular-nums">{{ $row['paisa'] === null ? '-' : Money::show($row['paisa']) }}</span></li>@endforeach</ul>
            @if ($good > 0)<form method="POST" action="{{ route('panel.diag_tests.many.store') }}" class="mt-3 border-t border-gray-100 pt-3">@csrf @method('PUT')<input type="hidden" name="kind" value="{{ $kind }}"><textarea name="lines" hidden>{{ $lines }}</textarea><p class="mb-2 text-sm text-gray-600">{{ __('diag_tests.many.group', ['kind' => __('diag_tests.options.kind.'.$kind)]) }}</p><button type="submit" class="btn-primary w-full justify-center sm:w-auto">{{ __('diag_tests.many.save', ['n' => Display::number($good)]) }}</button></form>@endif
        </section>
    @endif
    <form method="POST" action="{{ route('panel.diag_tests.many.look') }}" class="card max-w-2xl space-y-4" novalidate>@csrf
        <x-form.select name="kind" :label="__('diag_tests.many.kind')" :value="$kind" :options="__('diag_tests.options.kind')" required />
        <div><label for="lines" class="label">{{ __('diag_tests.fields.lines') }}</label><textarea id="lines" name="lines" rows="10" class="input" placeholder="{{ __('diag_tests.many.example') }}">{{ $text }}</textarea><p class="help">{{ __('diag_tests.many.help') }}</p>@error('lines')<p class="error">{{ $message }}</p>@enderror</div>
        <button type="submit" @class(['btn-primary' => $good === 0, 'btn-secondary' => $good > 0])>{{ __($found === null ? 'diag_tests.many.show' : 'diag_tests.many.again') }}</button>
        <a href="{{ route('panel.diag_tests.index') }}" class="btn-link">{{ __('ui.cancel') }}</a>
    </form>
</x-layouts.panel>
