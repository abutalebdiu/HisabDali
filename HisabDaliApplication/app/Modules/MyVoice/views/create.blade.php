{{-- M56.05 Say or write a sentence. The microphone of the keyboard works by itself; the button of the page is off until the person switches it on. Needs $mic (since when, or null), $text, $kinds. Written by hand (batch 34). --}}
@php $w = fn (string $k, array $v = []) => __('my_voice.'.$k, $v); @endphp
<x-layouts.panel :title="$w('title')">
    <h1 class="text-xl font-semibold sm:text-2xl">{{ $w('title') }}</h1>
    <p class="mb-4 mt-1 max-w-3xl text-sm text-gray-600">{{ $w('help') }}</p>
    @if ($kinds === [])<p class="card max-w-3xl">{{ $w('no_kinds') }}</p>@else
    <form method="POST" action="{{ route('panel.my_voice.store') }}" class="card max-w-3xl space-y-3" novalidate>@csrf
        <div><label for="text" class="label !text-base">{{ $w('text') }}</label>
            <textarea id="text" name="text" rows="3" maxlength="{{ config('hisabdali.my_voice.max') }}" lang="bn" autofocus @class(['input text-lg', 'input-error' => $errors->has('text')])>{{ $text }}</textarea>
            @error('text')<p class="error" role="alert">{{ $message }}</p>@enderror
            <p class="help">{{ $w('keyboard') }}</p></div>
        <div class="flex flex-wrap items-center gap-2"><button type="submit" class="btn-primary min-h-12">{{ $w('read') }}</button>
            @include('my_voice::partials.mic_button', ['box' => 'text'])</div>
    </form>
    <section class="mt-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ $w('examples_title') }}</h2><ul class="mt-1 list-disc space-y-1 pl-5 text-gray-700">@foreach ((array) $w('examples') as $line)<li lang="bn">{{ $line }}</li>@endforeach</ul><p class="help mt-2">{{ $w('private') }}</p></section>
    @include('my_voice::partials.mic_switch', ['action' => route('panel.my_voice.mic')])
    @endif
</x-layouts.panel>
