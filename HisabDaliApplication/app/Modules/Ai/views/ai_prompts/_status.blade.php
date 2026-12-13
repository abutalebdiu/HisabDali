{{-- M36.01 A prompt version's status chip. Added by hand. --}}
<span @class([
    'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
    'bg-emerald-100 text-emerald-800' => $aiPrompt->status === 'active',
    'bg-amber-100 text-amber-800' => $aiPrompt->status === 'draft',
    'bg-gray-100 text-gray-700' => $aiPrompt->status === 'retired',
])>{{ __('ai_prompts.options.status.'.$aiPrompt->status) }}</span>
