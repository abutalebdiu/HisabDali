{{-- M44.01 What is given out about a group: a text to copy, and a link to the paper. Needs $group, $text, $warnings. Added by hand (batch 27). --}}
<x-layouts.panel :title="__('travel_packages.paper.title')">
    <p class="mb-2 text-sm"><a href="{{ route('panel.travel_packages.groups.show', $group) }}" class="btn-link !px-0">← {{ $group->name }}</a></p>
    <div class="mb-3 flex flex-wrap items-center justify-between gap-3"><h1 class="text-xl font-semibold sm:text-2xl">{{ __('travel_packages.paper.title') }}</h1><a href="{{ route('panel.travel_packages.groups.paper', ['travelGroup' => $group, 'print' => 1]) }}" class="btn-primary">{{ __('travel_packages.paper.print') }}</a></div>
    @include('travel_packages::partials.warnings')
    <section class="card max-w-2xl"><label for="share_text" class="font-semibold">{{ __('travel_packages.paper.text_title') }}</label><p class="help">{{ __('travel_packages.paper.text_help') }}</p>
        <textarea id="share_text" rows="18" class="input mt-2">{{ $text }}</textarea>
        <button type="button" class="btn-secondary mt-3" data-copy-text hidden data-done="{{ __('travel_packages.paper.copied') }}">{{ __('travel_packages.paper.copy') }}</button>
    </section>
    <script>
        (function () {
            const button = document.querySelector('[data-copy-text]'), field = document.getElementById('share_text');
            button.hidden = false;
            button.addEventListener('click', async () => {
                try { await navigator.clipboard.writeText(field.value); } catch { field.select(); document.execCommand('copy'); }
                button.textContent = button.dataset.done;
            });
        })();
    </script>
</x-layouts.panel>
