{{-- M63.04 The proof of who sold a used phone: last four of the NID, whole on a press, the picture on its own private address. Needs $phone, $paper, $whole, $goes. Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('used_papers.title')">
    <a href="{{ route('panel.used_phones.show', $phone) }}" class="btn-link !px-0">← {{ $phone->label() }}</a>
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('used_papers.title') }}</h1>
    <section class="card max-w-3xl space-y-3">
        <p>{{ $phone->party?->name }}</p>
        @if ($paper->nid_last4)
            <p>{{ __('used_papers.show.last4') }}: <span class="font-semibold tabular-nums">{{ $whole ? Display::digits((string) $paper->nid) : '••••'.Display::digits($paper->nid_last4) }}</span></p>
            @unless ($whole)<form method="POST" action="{{ route('panel.used_phones.papers.number', $phone) }}">@csrf<button type="submit" class="btn-secondary">{{ __('used_papers.show.whole') }}</button><p class="help">{{ __('used_papers.show.whole_help') }}</p></form>@endunless
        @else<p class="text-gray-600">{{ __('used_papers.show.no_nid') }}</p>@endif
        @if ($paper->photo_path)<p><a href="{{ route('panel.used_phones.papers.photo', $phone) }}" class="btn-secondary" target="_blank" rel="noopener">{{ __('used_papers.show.photo') }}</a></p>@else<p class="text-gray-600">{{ __('used_papers.show.no_photo') }}</p>@endif
        <p class="text-sm text-gray-600">{{ __('used_papers.show.told', ['day' => Display::date($paper->told_at)]) }}. {{ __('used_papers.show.goes', ['day' => \App\Modules\UsedPhones\Support\UsedBook::day($goes)]) }}</p>
    </section>
    <form method="POST" action="{{ route('panel.used_phones.papers.clear', $phone) }}" class="card mt-4 max-w-3xl">@csrf @method('DELETE')<x-form.checkbox name="yes" :label="__('used_papers.show.yes')" /><button type="submit" class="btn-secondary mt-3 text-rose-700">{{ __('used_papers.show.clear') }}</button></form>
</x-layouts.panel>
