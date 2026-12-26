{{-- M63.04 Asked once, never required: does the shop want to keep papers of who sells phones to it? Needs $papers. Added by hand (batch 38). --}}
@if ($papers['ask_paper'] === null)
    <form method="POST" action="{{ route('panel.used_phones.settings.save') }}" class="card mb-4 max-w-3xl">@csrf @method('PUT')<input type="hidden" name="back" value="1">
        <h2 class="font-semibold">{{ __('used_papers.ask.title') }}</h2><p class="mt-1 text-sm text-gray-700">{{ __('used_papers.ask.text', ['n' => \App\Support\Display::number($papers['paper_months'])]) }}</p>
        <div class="mt-3 flex flex-wrap gap-2"><button type="submit" name="ask_paper" value="1" class="btn-secondary">{{ __('used_papers.ask.yes') }}</button><button type="submit" name="ask_paper" value="0" class="btn-secondary">{{ __('used_papers.ask.no') }}</button></div></form>
@endif
