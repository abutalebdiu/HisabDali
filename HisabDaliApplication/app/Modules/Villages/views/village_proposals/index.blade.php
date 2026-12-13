{{--
    M03.07 This business's village proposals (panel). Added by hand (the generated list
    moved to the panel): each proposal with its place, who sent it and the result in the
    words of MSG-M03.07-03 to 05; one card per proposal on a phone.
--}}
@php
    use App\Support\Display;
    $result = function ($p) {
        return match ($p->status) {
            'approved' => __('villages.msg.approved', ['name' => $p->name_bn]),
            'merged' => __('villages.msg.merged', ['name' => $p->name_bn, 'target' => $p->village?->label()]),
            'rejected' => __('villages.msg.rejected', ['name' => $p->name_bn, 'note' => $p->decision_note]),
            default => null,
        };
    };
@endphp

<x-layouts.panel :title="__('villages.panel_title')">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-1">
        <h1 class="text-xl sm:text-2xl font-semibold">{{ __('villages.panel_title') }}</h1>
        <a href="{{ route('panel.village_proposals.create') }}" class="btn-primary">@include('site.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4']) {{ __('villages.new') }}</a>
    </div>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('villages.panel_intro') }}</p>

    @if ($proposals->isEmpty())
        <p class="card text-gray-600">{{ __('villages.mine_empty') }}</p>
    @else
        {{-- Phone: one card per proposal --}}
        <div class="space-y-2 sm:hidden">
            @foreach ($proposals as $proposal)
                <div class="card !p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-gray-900">{{ $proposal->name_bn }}</p>
                            <p class="text-xs text-gray-500">{{ $proposal->union?->displayLabel() }}</p>
                            <p class="text-xs text-gray-500">{{ $proposal->proposer?->name }} · {{ Display::date($proposal->created_at) }}</p>
                        </div>
                        @include('villages::villages._status', ['status' => $proposal->status])
                    </div>
                    @if ($text = $result($proposal))<p class="mt-2 text-sm text-gray-700">{{ $text }}</p>@endif
                </div>
            @endforeach
        </div>

        {{-- Wider screens: table --}}
        <div class="card overflow-x-auto p-0 hidden sm:block">
            <table class="table">
                <thead>
                    <tr>
                        <th>{{ __('villages.fields.name_bn') }}</th>
                        <th>{{ __('villages.where') }}</th>
                        <th>{{ __('villages.sent_on') }}</th>
                        <th>{{ __('villages.fields.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($proposals as $proposal)
                        <tr>
                            <td>
                                <span class="font-medium text-gray-900">{{ $proposal->name_bn }}</span>
                                <span class="block text-xs text-gray-500">{{ __('villages.options.type.'.$proposal->type) }} · {{ $proposal->proposer?->name }}</span>
                            </td>
                            <td class="text-sm">{{ $proposal->union?->displayLabel() }}</td>
                            <td class="text-sm text-gray-600">{{ Display::date($proposal->created_at) }}</td>
                            <td>
                                @include('villages::villages._status', ['status' => $proposal->status])
                                @if ($text = $result($proposal))<span class="block mt-1 text-xs text-gray-600 max-w-xs">{{ $text }}</span>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $proposals->links() }}</div>
    @endif
</x-layouts.panel>
