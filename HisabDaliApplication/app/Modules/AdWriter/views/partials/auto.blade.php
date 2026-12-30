{{-- M80.17 The switch "এখনো আছে? is answered by itself" on the page of one's own ad. Needs $ad. Added by hand (batch 48). --}}
@if (App\Modules\Classifieds\Support\AdSettings::get('chat_on') && in_array($ad->state, ['live', 'review', 'fix', 'expired'], true))
    <section id="auto" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-5 shadow-sm">
        <h2 class="font-semibold text-gray-900">{{ __('ad_writer.auto.title') }}</h2>
        <p class="mt-1 text-sm text-gray-600">{{ __('ad_writer.auto.help') }}</p>
        <form method="POST" action="{{ route('account.ads.auto', $ad) }}" class="mt-3 flex flex-wrap items-center gap-3">
            @csrf
            <input type="hidden" name="on" value="{{ $ad->auto_there ? 0 : 1 }}">
            <span class="text-sm font-medium {{ $ad->auto_there ? 'text-emerald-700' : 'text-gray-700' }}">{{ __('ad_writer.auto.'.($ad->auto_there ? 'is_on' : 'is_off')) }}</span>
            <button type="submit" class="btn-secondary">{{ __('ad_writer.auto.'.($ad->auto_there ? 'off' : 'on')) }}</button>
        </form>
    </section>
@endif
