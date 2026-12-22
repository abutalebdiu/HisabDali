{{-- M22.05 The person's switch for HisabDali's news and offers; important messages have none. For a signed-in person, on the notices of the panel and of the website. Added by hand (batch 18). --}}
@auth('web')
    @php $wants = App\Modules\AreaMessages\Support\NewsStops::wants(auth('web')->user()); @endphp
    <form method="POST" action="{{ route('account.news') }}" class="{{ $class ?? 'card' }} flex flex-wrap items-center justify-between gap-3 text-sm" id="news">
        @csrf
        <input type="hidden" name="news" value="{{ $wants ? 0 : 1 }}">
        <div class="min-w-0 flex-1">
            <p class="font-medium text-gray-900">{{ __('area_messages.person.title') }}: {{ __('area_messages.person.'.($wants ? 'is_on' : 'is_off')) }}</p>
            <p class="text-gray-600">{{ __('area_messages.person.help') }}</p>
        </div>
        <button type="submit" class="btn-secondary h-10">{{ __('area_messages.person.'.($wants ? 'switch_off' : 'switch_on')) }}</button>
    </form>
@endauth
