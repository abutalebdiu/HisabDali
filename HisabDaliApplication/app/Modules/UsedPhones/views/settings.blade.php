{{-- M63.04 Whether the shop keeps papers of who sells phones to it, and how long (/panel/used_phones/settings). Needs $set, $range. Added by hand (batch 38). --}}
@php use App\Support\Display; @endphp
<x-layouts.panel :title="__('used_papers.settings.title')">
    @include('used_phones::partials.nav', ['at' => 'settings'])
    <h1 class="mb-4 text-xl font-semibold sm:text-2xl">{{ __('used_papers.settings.title') }}</h1>
    <form method="POST" action="{{ route('panel.used_phones.settings.save') }}" class="card max-w-3xl space-y-3" novalidate>@csrf @method('PUT')
        <h2 class="font-semibold">{{ __('used_papers.ask.title') }}</h2><p class="text-sm text-gray-700">{{ __('used_papers.ask.text', ['n' => Display::number($set['paper_months'])]) }}</p>
        <div class="flex flex-wrap gap-2">@foreach (['1' => 'yes', '0' => 'no'] as $value => $word)<label class="flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-2"><input type="radio" name="ask_paper" value="{{ $value }}" @checked($set['ask_paper'] !== null && (int) $set['ask_paper'] === (int) $value)> {{ __('used_papers.ask.'.$word) }}</label>@endforeach</div>
        @error('ask_paper')<p class="error">{{ $message }}</p>@enderror
        <x-form.number name="paper_months" :label="__('used_papers.fields.paper_months')" :value="$set['paper_months']" :decimals="0" />
        <p class="help">{{ __('used_papers.settings.help') }}</p><button type="submit" class="btn-primary">{{ __('used_papers.settings.save') }}</button></form>
</x-layouts.panel>
