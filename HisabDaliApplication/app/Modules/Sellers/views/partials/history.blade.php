{{-- Steps of an application or licence with their reasons, newest first. Needs $history and $forAdmin. Added by hand (batch 10). --}}
@php use App\Support\Display; @endphp
@if ($history->isEmpty())
    <p class="text-sm text-gray-600">{{ __('sellers.history.empty') }}</p>
@else
    <ol class="space-y-3 text-sm">
        @foreach ($history as $step)
            <li class="border-l-2 border-gray-200 pl-3">
                <p class="font-medium text-gray-900">{{ __('sellers.history.actions.'.$step->action) }}</p>
                @if ($step->reason)
                    <p class="text-gray-700">{{ $step->reason }}</p>
                @endif
                <p class="text-xs text-gray-500">{{ Display::digits($step->created_at?->timezone('Asia/Dhaka')->format('d-m-Y H:i') ?? '') }} · {{ $step->actorLabel($forAdmin) }}</p>
            </li>
        @endforeach
    </ol>
@endif
