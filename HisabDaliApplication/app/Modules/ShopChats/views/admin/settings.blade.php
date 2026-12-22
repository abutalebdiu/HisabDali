{{-- M20.04 The rules of the chat (/admin/shop_chats/settings). Needs $settings, $defaults. Added by hand (batch 17). --}}
@php use App\Modules\ShopChats\Support\ChatSettings; use App\Support\Access\Access; use App\Support\Display; $may = Access::allows('admin.settings.update'); $fields = __('shop_chat.settings.fields'); @endphp
<x-layouts.admin :title="__('shop_chat.settings.title')">
    <a href="{{ route('admin.shop_chats.index') }}" class="text-sm text-indigo-700 hover:underline">← {{ __('shop_chat.admin.title') }}</a>
    <h1 class="mt-2 mb-4 text-xl font-semibold">{{ __('shop_chat.settings.title') }}</h1>
    <form method="POST" action="{{ route('admin.shop_chats.settings.save') }}" class="card grid max-w-3xl gap-4 sm:grid-cols-2" novalidate>
        @csrf
        @method('PUT')
        <x-form.checkbox name="enabled" :label="$fields['enabled']" :checked="$settings['enabled']" :disabled="! $may" />
        <x-form.checkbox name="check_words" :label="$fields['check_words']" :checked="$settings['check_words']" :help="__('shop_chat.settings.words_help')" :disabled="! $may" />
        <x-form.select name="contacts" :label="$fields['contacts']" :value="$settings['contacts']" :options="__('shop_chat.settings.contacts')" :help="__('shop_chat.settings.start', ['value' => __('shop_chat.settings.contacts.'.$defaults['contacts'])])" :disabled="! $may" required />
        @foreach (array_keys(ChatSettings::RANGES) as $key)
            <x-form.number :name="$key" :label="$fields[$key]" :value="$settings[$key]" :decimals="0" :help="__('shop_chat.settings.start', ['value' => Display::number($defaults[$key])])" :disabled="! $may" required />
        @endforeach
        <div class="sm:col-span-2">@if ($may)<button type="submit" class="btn-primary !bg-indigo-600 hover:!bg-indigo-700">{{ __('ui.save') }}</button>@else<p class="help">{{ __('complaint.settings.only_super') }}</p>@endif</div>
    </form>
</x-layouts.admin>
