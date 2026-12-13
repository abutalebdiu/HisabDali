{{-- Bangla / English switch used on every website layout (FR-UI-11). --}}
<nav aria-label="{{ __('ui.language') }}" class="flex items-center rounded-lg border border-gray-200 bg-white p-0.5 text-sm">
    @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $code => $name)
        <a href="{{ route('locale.switch', $code) }}" lang="{{ $code }}"
           @class(['rounded-md px-2.5 py-1', 'bg-emerald-600 text-white' => app()->getLocale() === $code, 'text-gray-700 hover:bg-gray-100' => app()->getLocale() !== $code])
           @if (app()->getLocale() === $code) aria-current="true" @endif>{{ $name }}</a>
    @endforeach
</nav>
