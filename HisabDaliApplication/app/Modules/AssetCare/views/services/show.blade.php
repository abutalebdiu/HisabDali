{{-- M33.03 One service: when it is due, how often, each time it was done (/panel/asset_services/{id}). Needs $service, $at, $meters, $logs. Added by hand (batch 21). --}}
@php
    use App\Modules\AssetCare\Support\AssetCareSettings; use App\Modules\AssetCare\Support\Words; use App\Modules\Ledger\Support\Money; use App\Support\Access\Access; use App\Support\Display;
    $manages = Access::allows('core.asset.service.manage');
@endphp
<x-layouts.panel :title="$service->name">
    <a href="{{ route('panel.asset_services.index') }}" class="btn-link !px-0">← {{ __('asset_care.title') }}</a>
    <div class="mb-4 mt-1 flex flex-wrap items-center justify-between gap-3">
        <div><h1 class="flex flex-wrap items-center gap-2 text-xl font-semibold sm:text-2xl">{{ $service->name }} @include('asset_care::partials.state', ['state' => $at['state']])</h1><p class="text-sm text-gray-600"><a href="{{ route('panel.asset_services.asset', $service->asset_id) }}" class="hover:underline">{{ $service->asset->label() }}</a></p></div>
        @if ($service->isActive() && $service->asset->isActive() && Access::allows('core.asset.service.record'))<a href="{{ route('panel.asset_services.done', $service) }}" class="btn-primary">{{ __('asset_care.actions.done') }}</a>@endif
    </div>
    @foreach (['service', 'reason', 'reading', 'value', 'read_on', 'asset_id'] as $field) @error($field)<p class="card error mb-3 !mt-0" role="alert">{{ $message }}</p>@enderror @endforeach

    <div class="grid gap-4 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <section class="card">
                <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[10rem_1fr]">
                    @if ($service->isActive())<dt class="text-gray-500">{{ __('asset_care.fields.next') }}</dt><dd class="font-medium">@foreach (Words::due($service, $at) as $line)<span class="block">{{ $line }}</span>@endforeach</dd>
                    @else<dt class="text-gray-500">{{ __('asset_care.states.stopped') }}</dt><dd>{{ Display::date($service->stopped_at?->timezone('Asia/Dhaka')) }}@if ($service->stop_reason) · {{ $service->stop_reason }}@endif</dd>@endif
                    <dt class="text-gray-500">{{ __('asset_care.fields.interval') }}</dt><dd>{{ Words::every($service) }}</dd>
                    <dt class="text-gray-500">{{ __('asset_care.fields.last') }}</dt><dd>{{ Display::date($service->last_on ?? $service->start_on) }}</dd>
                    @if ($service->party)<dt class="text-gray-500">{{ __('asset_care.fields.party_id') }}</dt><dd>{{ $service->party->name }}</dd>@endif
                    @if ($service->expected_paisa)<dt class="text-gray-500">{{ __('asset_care.fields.expected') }}</dt><dd>{{ Money::show($service->expected_paisa) }}</dd>@endif
                    @if ($service->note)<dt class="text-gray-500">{{ __('asset_care.fields.note') }}</dt><dd class="whitespace-pre-line">{{ $service->note }}</dd>@endif
                </dl>
            </section>
            <section class="card" aria-labelledby="logs-title">
                <h2 id="logs-title" class="font-semibold">{{ __('asset_care.log.title') }}</h2>
                @if ($logs->isEmpty())<p class="mt-1 text-sm text-gray-500">{{ __('asset_care.log.none') }}</p>
                @else<ul class="divide-y divide-gray-100">@foreach ($logs as $log) @include('asset_care::partials.log', ['named' => false]) @endforeach</ul>{{ $logs->links() }}@endif
            </section>
        </div>
        <aside class="space-y-4">
            @if ($service->run_kind)
                <section class="card" aria-labelledby="meter-title">
                    <h2 id="meter-title" class="mb-1 font-semibold">{{ __('asset_care.reading.title') }}</h2>
                    @include('asset_care::partials.meter')
                    @if ($service->asset->isActive() && Access::allows('core.asset.service.record'))<div class="mt-3">@include('asset_care::partials.reading_form', ['asset' => $service->asset, 'kind' => $service->run_kind, 'from' => 'service'])</div>@endif
                    <a href="{{ route('panel.asset_services.readings', ['asset' => $service->asset_id]) }}" class="btn-link !px-0">{{ __('asset_care.readings_title') }}</a>
                </section>
            @endif
            @if ($manages)
                <section class="card space-y-3 text-sm">
                    @if ($service->isActive())
                        <a href="{{ route('panel.asset_services.edit', $service) }}" class="btn-secondary w-full justify-center">{{ __('ui.edit') }}</a>
                        <form method="POST" action="{{ route('panel.asset_services.stop', $service) }}" class="space-y-2" novalidate>@csrf
                            <x-form.text name="reason" id="stop_reason" :label="__('asset_care.fields.reason')" maxlength="200" :help="__('asset_care.help.stop')" />
                            <button type="submit" class="btn-secondary w-full justify-center">{{ __('asset_care.actions.stop') }}</button>
                        </form>
                    @elseif ($service->asset->isActive())
                        <form method="POST" action="{{ route('panel.asset_services.start', $service) }}">@csrf<button type="submit" class="btn-primary w-full justify-center">{{ __('asset_care.actions.start') }}</button></form>
                    @endif
                    @if ($logs->total() === 0)<form method="POST" action="{{ route('panel.asset_services.destroy', $service) }}">@csrf @method('DELETE')<button type="submit" class="btn-link !px-0 !text-red-700">{{ __('asset_care.actions.delete') }}</button></form>@endif
                </section>
            @endif
        </aside>
    </div>
</x-layouts.panel>
