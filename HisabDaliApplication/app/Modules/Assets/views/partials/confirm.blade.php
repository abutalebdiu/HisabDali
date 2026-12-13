{{--
    Warnings that need a "yes" before saving (MSG-M33.01-08, MSG-M05.02-05,
    -07, MSG-M05.03-08, -13): the request adds them as errors under
    "confirm.<key>"; each shows here with a tick box confirm[<key>].
    Added by hand.
--}}
@php
    $asks = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'confirm.'));
@endphp
@if ($asks->isNotEmpty())
    <section class="card border-amber-300 bg-amber-50" role="alert">
        <h2 class="font-semibold text-amber-900">{{ __('assets.confirm_title') }}</h2>
        <div class="mt-2 space-y-2">
            @foreach ($asks as $key => $messages)
                @php $name = substr($key, strlen('confirm.')); @endphp
                <label class="flex items-start gap-2 text-sm text-amber-900">
                    <input type="checkbox" name="confirm[{{ $name }}]" value="1" class="mt-0.5 size-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-600">
                    <span>{{ $messages[0] }} <span class="font-medium">{{ __('assets.confirm_yes') }}</span></span>
                </label>
            @endforeach
        </div>
    </section>
@endif
