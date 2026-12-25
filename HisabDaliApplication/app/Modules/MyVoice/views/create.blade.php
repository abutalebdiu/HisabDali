{{-- M56.05 Say or write a sentence. The microphone of the keyboard works by itself; the button of the page is off until the person switches it on. Needs $mic (since when, or null), $text, $kinds. Written by hand (batch 34). --}}
@php use App\Support\Display; $w = fn (string $k, array $v = []) => __('my_voice.'.$k, $v); @endphp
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
            @if ($mic)<button type="button" id="voice_mic" class="btn-secondary min-h-12" hidden>{{ $w('mic.speak') }}</button><span id="voice_say" class="text-sm text-gray-600" role="status"></span>@endif</div>
    </form>
    <section class="mt-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ $w('examples_title') }}</h2><ul class="mt-1 list-disc space-y-1 pl-5 text-gray-700">@foreach ((array) $w('examples') as $line)<li lang="bn">{{ $line }}</li>@endforeach</ul><p class="help mt-2">{{ $w('private') }}</p></section>
    <section class="card mt-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ $w('mic.title') }}</h2>
        <p class="mt-1">{{ $mic ? $w('mic.on', ['day' => Display::date(\Illuminate\Support\Carbon::parse($mic)->timezone('Asia/Dhaka'))]) : $w('mic.off') }}</p>
        <form method="POST" action="{{ route('panel.my_voice.mic') }}" class="mt-3">@csrf<input type="hidden" name="on" value="{{ $mic ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ $w($mic ? 'mic.turn_off' : 'mic.turn_on') }}</button></form></section>
    @if ($mic)
        <script>
            (() => {
                const Speech = window.SpeechRecognition || window.webkitSpeechRecognition, button = document.getElementById('voice_mic'), say = document.getElementById('voice_say'), box = document.getElementById('text');
                if (! Speech) { say.textContent = {{ \Illuminate\Support\Js::from($w('mic.none')) }}; return; }
                button.hidden = false;
                button.addEventListener('click', () => {
                    const ear = new Speech(); let heard = false;
                    ear.lang = 'bn-BD'; ear.interimResults = false;
                    ear.onstart = () => { button.disabled = true; say.textContent = {{ \Illuminate\Support\Js::from($w('mic.listening')) }}; };
                    ear.onresult = (e) => { heard = true; box.value = (box.value + ' ' + Array.from(e.results).map((r) => r[0].transcript).join(' ')).trim(); say.textContent = ''; };
                    ear.onerror = () => { say.textContent = {{ \Illuminate\Support\Js::from($w('mic.failed')) }}; };
                    ear.onend = () => { button.disabled = false; if (! heard) say.textContent = {{ \Illuminate\Support\Js::from($w('mic.failed')) }}; box.focus(); };
                    ear.start();
                });
            })();
        </script>
    @endif
    @endif
</x-layouts.panel>
