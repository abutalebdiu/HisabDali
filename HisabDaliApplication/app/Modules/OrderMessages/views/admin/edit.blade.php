{{-- M22.04 The words of one notice. Needs $side, $notice, $event, $words, $shown, $places, $own. Added by hand (batch 15). --}}
@php use App\Modules\OrderMessages\Support\OrderEvents; use App\Modules\OrderMessages\Support\OrderMessageSettings; use App\Modules\Sms\Support\SmsText; use App\Support\Display; @endphp
<x-layouts.admin :title="__('order_messages.edit_title')">
    <p class="mb-3 text-sm"><a href="{{ route('admin.order_messages.index') }}" class="text-indigo-700 hover:underline">{{ __('order_messages.back') }}</a></p>
    <h1 class="text-xl sm:text-2xl font-semibold text-gray-900">{{ OrderEvents::label($side, $event) }}</h1>
    <p class="mt-1 mb-4 text-sm text-gray-600">{{ __('order_messages.sides.'.$side) }} · {{ __('order_messages.notices.'.$side.'.'.$notice) }}</p>

    <div class="grid gap-6 lg:grid-cols-3">
        <form method="POST" action="{{ route('admin.order_messages.words', [$side, $notice]) }}" class="card space-y-4 lg:col-span-2" novalidate>
            @csrf
            @method('PUT')
            @foreach ($words as $part => $texts)
                @foreach ($texts as $locale => $text)
                    @if ($part === 'title')
                        <x-form.text :name="$part.'_'.$locale" :label="__('order_messages.fields.'.$part.'_'.$locale)" :value="$text" :maxlength="OrderMessageSettings::get('title_max')" required />
                    @else
                        <x-form.textarea :name="$part.'_'.$locale" :label="__('order_messages.fields.'.$part.'_'.$locale)" :value="$text" :maxlength="OrderMessageSettings::get($part.'_max')" rows="2" required />
                    @endif
                @endforeach
            @endforeach
            @allowed('admin.order_message.update')
            <button type="submit" class="btn-primary h-11 px-6 !bg-indigo-600 hover:!bg-indigo-700">{{ __('order_messages.save') }}</button>
            @endallowed
        </form>

        <aside class="space-y-4">
            <section class="card text-sm">
                <h2 class="font-semibold text-gray-900">{{ __('order_messages.places') }}</h2>
                <ul class="mt-2 space-y-1">
                    @foreach ($places as $place)<li><code class="rounded bg-gray-100 px-1">{{ '{'.$place.'}' }}</code> {{ __('order_messages.place.'.$place) }}</li>@endforeach
                </ul>
            </section>
            <section class="card text-sm">
                <h2 class="font-semibold text-gray-900">{{ __('order_messages.example') }}</h2>
                @foreach (['bn', 'en'] as $locale)
                    @isset($shown['title'])<div class="mt-3 rounded-lg bg-gray-50 p-3"><p class="font-medium">{{ $shown['title'][$locale] }}</p><p class="mt-1 text-gray-700">{{ $shown['body'][$locale] }}</p></div>@endisset
                    @isset($shown['sms'])<p class="mt-2 rounded-lg border border-gray-200 p-3">{{ $shown['sms'][$locale] }} <span class="block text-xs text-gray-500">SMS · {{ __('order_messages.one_sms', ['count' => Display::number(SmsText::segments((string) $shown['sms'][$locale]))]) }}</span></p>@endisset
                @endforeach
            </section>
            @if ($own)
                @allowed('admin.order_message.update')
                <form method="POST" action="{{ route('admin.order_messages.reset', [$side, $notice]) }}" onsubmit="return confirm(@js(__('order_messages.reset_confirm')))">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn-secondary">{{ __('order_messages.reset') }}</button>
                </form>
                @endallowed
            @endif
        </aside>
    </div>
</x-layouts.admin>
