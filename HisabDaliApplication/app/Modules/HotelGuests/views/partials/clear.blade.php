{{-- M69.03 The paper of a guest goes for good, after a tick. Needs $guest. Added by hand (batch 41). --}}
<p class="help mt-2">{{ __('hotel_papers.paper.clear_help') }}</p>
<form method="POST" action="{{ route('panel.hotel_guests.paper.clear', $guest) }}" class="mt-2 space-y-2">@csrf @method('DELETE')<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="yes" value="1" class="h-5 w-5 rounded border-gray-300"> {{ __('hotel_papers.paper.yes') }}</label><button type="submit" class="btn-danger">{{ __('hotel_papers.paper.clear') }}</button></form>
