{{-- M52 What is kept hidden, and the AI switch of a home (/panel/home_privacy). Needs $state, $moduleOn, $consent, $family, $type (a mess and a landlord read words of their own, batch 33). Added by hand (batch 32). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __((\Illuminate\Support\Facades\Lang::has('home.privacy_'.$type.'.'.$k) ? 'home.privacy_'.$type : 'home.privacy').'.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="mb-1 text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 max-w-2xl text-sm text-gray-600">{{ $w('intro') }}</p>
    <section class="card mb-4 max-w-2xl">
        <h2 class="font-semibold">{{ $w('hidden') }}</h2>
        <ul class="mt-2 list-disc space-y-1 pl-5 text-sm">@foreach ((array) $w('hidden_list') as $line)<li>{{ $line }}</li>@endforeach</ul>
        <h2 class="mt-4 font-semibold">{{ $w('open') }}</h2>
        <p class="mt-1 text-sm">{{ $w('open_text') }}</p>
    </section>
    <section class="card max-w-2xl">
        <h2 class="font-semibold">{{ $w('ai') }}</h2>
        <p class="mt-1 text-lg font-semibold">{{ $w($state['on'] ? 'is_on' : 'is_off') }}</p>
        @if ($state['at'])<p class="help">{{ $w('since', ['day' => Display::date(\Illuminate\Support\Carbon::parse($state['at'])->timezone('Asia/Dhaka'))]) }}</p>@endif
        <p class="mt-2 text-sm">{{ $w('ai_text') }}</p>
        @if ($family)<p class="mt-2 text-sm">{{ $w('ai_family') }}</p>@endif
        @if ($state['on'] && ! $moduleOn)<p class="help mt-2">{{ $w('no_module') }}</p>@endif
        @if ($state['on'] && ! $consent)<p class="help mt-2">{{ $w('no_consent') }}</p>@endif
        <form method="POST" action="{{ route('panel.home_privacy.update') }}" class="mt-3">@csrf @method('PUT')
            <input type="hidden" name="on" value="{{ $state['on'] ? 0 : 1 }}">
            <button type="submit" class="{{ $state['on'] ? 'btn-secondary' : 'btn-primary' }}">{{ $w($state['on'] ? 'turn_off' : 'turn_on') }}</button>
        </form>
    </section>
</x-layouts.panel>
