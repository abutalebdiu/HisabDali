{{-- The microphone button beside a text box, for every page where a person may speak instead of typing (M56.05, M36.02).
     The browser itself turns the voice into text (bn-BD); no sound comes to us. Not drawn before the person agreed (Mic::since);
     hidden where the browser cannot do it, and the text box works as ever.
     Needs $mic (since when, or null) and $box (id of the text box); $flag: id of a hidden field that gets "voice". Added by hand (batch 50). --}}
@if ($mic)
    <button type="button" id="voice_mic" class="btn-secondary min-h-12" hidden>{{ __('my_voice.mic.speak') }}</button><span id="voice_say" class="text-sm text-gray-600" role="status"></span>
    <script>
        (() => {
            const Speech = window.SpeechRecognition || window.webkitSpeechRecognition, button = document.getElementById('voice_mic'), say = document.getElementById('voice_say');
            if (! Speech) { say.textContent = {{ \Illuminate\Support\Js::from(__('my_voice.mic.none')) }}; return; }
            button.hidden = false;
            button.addEventListener('click', () => {
                const ear = new Speech(), box = document.getElementById({{ \Illuminate\Support\Js::from($box) }}), flag = document.getElementById({{ \Illuminate\Support\Js::from($flag ?? '') }}); let heard = false;
                ear.lang = 'bn-BD'; ear.interimResults = false;
                ear.onstart = () => { button.disabled = true; say.textContent = {{ \Illuminate\Support\Js::from(__('my_voice.mic.listening')) }}; };
                ear.onresult = (e) => { heard = true; box.value = (box.value + ' ' + Array.from(e.results).map((r) => r[0].transcript).join(' ')).trim(); say.textContent = ''; if (flag) flag.value = 'voice'; };
                ear.onerror = () => { say.textContent = {{ \Illuminate\Support\Js::from(__('my_voice.mic.failed')) }}; };
                ear.onend = () => { button.disabled = false; if (! heard) say.textContent = {{ \Illuminate\Support\Js::from(__('my_voice.mic.failed')) }}; box.focus(); };
                ear.start();
            });
        })();
    </script>
@endif
