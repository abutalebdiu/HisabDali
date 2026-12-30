{{-- What happens to the voice, and the person's own switch for the microphone button. One answer holds for every page of this business that has the button.
     Needs $mic (since when, or null) and $action (address of the switch). Added by hand (batch 50). --}}
<section class="card mt-4 max-w-3xl text-sm"><h2 class="font-semibold">{{ __('my_voice.mic.title') }}</h2>
    <p class="mt-1">{{ $mic ? __('my_voice.mic.on', ['day' => \App\Support\Display::date(\Illuminate\Support\Carbon::parse($mic)->timezone('Asia/Dhaka'))]) : __('my_voice.mic.off') }}</p>
    <form method="POST" action="{{ $action }}" class="mt-3">@csrf<input type="hidden" name="on" value="{{ $mic ? 0 : 1 }}"><button type="submit" class="btn-secondary">{{ __('my_voice.mic.'.($mic ? 'turn_off' : 'turn_on')) }}</button></form></section>
