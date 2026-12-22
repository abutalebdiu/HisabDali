{{-- Needs $recon. --}}
<span @class(['shrink-0 rounded-full px-2 py-0.5 text-xs ring-1 ring-inset', 'bg-emerald-50 text-emerald-800 ring-emerald-200' => ! $recon->isOpen(), 'bg-amber-50 text-amber-800 ring-amber-200' => $recon->isOpen()])>{{ __('bank_recons.states.'.$recon->state) }}</span>
