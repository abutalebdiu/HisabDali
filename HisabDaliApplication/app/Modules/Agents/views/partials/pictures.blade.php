{{-- M19.05 The three pictures of an application. Needs $have (kinds given before). Added by hand (batch 17). --}}
@php use App\Modules\Agents\Models\AgentPaper; use App\Modules\Agents\Support\AgentSettings; @endphp
<div class="grid gap-4 sm:grid-cols-3">
    @foreach (AgentPaper::KINDS as $kind)
        <div>
            <label for="paper_{{ $kind }}" class="label">{{ __('agents.papers.'.$kind) }}@unless (in_array($kind, $have, true)) <span class="text-red-600">*</span>@endunless</label>
            <input type="file" id="paper_{{ $kind }}" name="papers[{{ $kind }}]" accept="{{ collect((array) AgentSettings::get('photo_mimes'))->map(fn ($m) => '.'.$m)->join(',') }}" class="block w-full text-sm">
            @if (in_array($kind, $have, true))<p class="help">{{ __('agents.apply.picture_have') }} <a href="{{ route('agent.paper', $kind) }}" target="_blank" rel="noopener" class="underline">{{ __('agents.apply.see') }}</a></p>@else<p class="help">{{ __('agents.apply.picture_help') }}</p>@endif
            @error('papers.'.$kind)<p class="error">{{ $message }}</p>@enderror
        </div>
    @endforeach
</div>
