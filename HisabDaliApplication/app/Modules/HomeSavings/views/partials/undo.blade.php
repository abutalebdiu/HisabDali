{{-- M52.03, M52.04 Take back one entry: a reason is tapped, nothing need be typed. Needs $to (address). Added by hand (batch 32). --}}
<details class="mt-1"><summary class="cursor-pointer text-xs text-gray-600 underline">{{ __('home_savings.undo') }}</summary>
    <form method="POST" action="{{ $to }}" class="mt-2 flex flex-wrap gap-2">@csrf
        @foreach ((array) __('home_savings.undo_reasons') as $key => $words)<button type="submit" name="reason" value="{{ $key }}" class="rounded-full border border-gray-300 px-3 py-1.5 text-xs hover:bg-gray-50">{{ $words }}</button>@endforeach</form></details>
