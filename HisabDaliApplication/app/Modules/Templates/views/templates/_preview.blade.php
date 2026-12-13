{{--
    M22.03 Preview with sample values (Added by hand): Bangla and English, each with its title
    (in-app), the filled-in text and, for SMS, the encoding, characters and SMS parts.
    Needs $notificationTemplate (channel, max_segments, body_en) and $previews from preview().
--}}
@php use App\Support\Display; @endphp
<div class="card">
    <h2 class="font-semibold">{{ __('templates.preview') }}</h2>
    <p class="text-xs text-gray-500 mb-3">{{ __('templates.preview_help') }}</p>
    <div class="grid gap-4 md:grid-cols-2">
        @foreach (['bn', 'en'] as $locale)
            @php
                $p = $previews[$locale];
                $c = $p['count'];
                $over = $notificationTemplate->channel === 'sms' && $notificationTemplate->max_segments && $c['segments'] > $notificationTemplate->max_segments;
            @endphp
            <div>
                <p class="text-xs font-medium text-gray-500 mb-1">{{ __('templates.preview_'.$locale) }}</p>
                <div class="rounded-2xl bg-gray-100 p-3">
                    @if ($p['title'])<p class="text-sm font-semibold text-gray-900">{{ $p['title'] }}</p>@endif
                    <p class="text-sm text-gray-800 whitespace-pre-line break-words">{{ $p['body'] }}</p>
                </div>
                @if ($locale === 'en' && blank($notificationTemplate->body_en))
                    <p class="mt-1 text-xs text-amber-700">{{ __('templates.en_fallback') }}</p>
                @endif
                <p @class(['mt-1 text-xs', 'text-rose-700' => $over, 'text-gray-500' => ! $over])>
                    @if ($notificationTemplate->channel === 'sms')
                        {{ __('templates.counter', ['encoding' => __('templates.encoding.'.$c['encoding']), 'chars' => Display::number($c['chars']), 'segments' => Display::number($c['segments'])]) }}
                        @if ($notificationTemplate->max_segments) · {{ __('templates.max_segments_short', ['max' => Display::number($notificationTemplate->max_segments)]) }}@endif
                    @else
                        {{ __('templates.counter_chars', ['chars' => Display::number(mb_strlen($p['body'])), 'max' => Display::number(config('hisabdali.templates.'.($notificationTemplate->channel === 'push' ? 'push_max_chars' : 'in_app_max_chars'), $notificationTemplate->channel === 'push' ? 120 : 500))]) }}
                    @endif
                </p>
            </div>
        @endforeach
    </div>
    @if ($notificationTemplate->channel === 'sms')
        <p class="mt-3 text-xs text-gray-500">{{ __('templates.counter_rule') }}</p>
    @endif
</div>
