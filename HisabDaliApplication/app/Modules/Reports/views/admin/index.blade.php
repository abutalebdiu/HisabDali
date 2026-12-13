{{--
    M23.06 Admin: platform reports (PG-D22 list in R1) and the read-only catalogue
    of every report and card (FR-M23.06-05, -12). Added by hand (no hisab:crud: no table).
    The catalogue shows to holders of admin.module.update, with the BR-M23.06-02
    check result on top; nothing here can be changed (MSG-M31.01-05).
--}}
@php
    use App\Modules\Reports\Support\ReportSettings;
    use App\Support\Display;
    $en = app()->getLocale() === 'en';
    $dash = '—';
@endphp
<x-layouts.admin :title="__('reports.admin.title')">
    <h1 class="text-xl sm:text-2xl font-semibold mb-1">{{ __('reports.admin.title') }}</h1>
    <p class="text-sm text-gray-600 mb-4 max-w-2xl">{{ __('reports.admin.intro') }}</p>

    <section class="mb-8" aria-labelledby="platform-title">
        <h2 id="platform-title" class="font-semibold mb-2">{{ __('reports.admin.platform') }}</h2>
        @if ($reports === [])
            <p class="card text-gray-600">{{ __('reports.admin.no_platform') }}</p>
        @else
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($reports as $e)
                    <li>
                        @if ($e['url'])<a href="{{ $e['url'] }}" class="card block h-full hover:border-indigo-300">@else<div class="card h-full opacity-70">@endif
                            <span class="block font-medium">{{ $e['label'] }}</span>
                            @if ($e['description'] !== '')<span class="block text-sm text-gray-600">{{ $e['description'] }}</span>@endif
                            <span class="mt-2 flex flex-wrap gap-1 text-[11px]">
                                @if ($e['doc_id'])<span class="rounded bg-gray-100 px-1.5 py-0.5 text-gray-600">{{ $e['doc_id'] }}</span>@endif
                                @foreach ($e['export_formats'] as $f)
                                    <span class="rounded border border-gray-200 px-1.5 py-0.5 text-gray-600">{{ __('reports.export.formats.'.$f) }}</span>
                                @endforeach
                            </span>
                        @if ($e['url'])</a>@else</div>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @if ($showCatalogue)
        <section aria-labelledby="catalogue-title">
            <h2 id="catalogue-title" class="font-semibold mb-1">{{ __('reports.admin.catalogue') }}</h2>
            <p class="text-sm text-gray-600 mb-3">{{ __('reports.admin.catalogue_note') }}</p>

            @if ($registryErrors === [])
                <p class="mb-3 rounded-lg bg-emerald-50 px-4 py-2 text-sm text-emerald-800">{{ __('reports.admin.check_ok') }}</p>
            @else
                <div class="mb-3 rounded-lg bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">
                    <p class="font-medium">{{ __('reports.admin.check_failed', ['count' => Display::number(count($registryErrors))]) }}</p>
                    <ul class="mt-1 list-disc pl-5 font-mono text-xs">
                        @foreach ($registryErrors as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <ul class="grid gap-2 sm:hidden">
                @foreach ($catalogue as $e)
                    <li class="card !p-3 text-sm">
                        <p class="font-medium">{{ $en ? $e['label_en'] : $e['label_bn'] }}</p>
                        <p class="font-mono text-xs text-gray-500 break-all">{{ $e['key'] }}</p>
                        <p class="text-xs text-gray-600">{{ __('reports.admin.types.'.($e['type'] === 'card' ? 'card' : $e['kind'])) }} · {{ $e['type'] === 'card' ? $e['widget'] : ReportSettings::groupLabel((string) $e['group']) }} · {{ $e['permission'] ?? __('reports.admin.any_member') }}</p>
                    </li>
                @endforeach
            </ul>
            <div class="card !p-0 overflow-x-auto hidden sm:block">
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('reports.admin.cols.entry') }}</th>
                            <th>{{ __('reports.admin.cols.kind') }}</th>
                            <th>{{ __('reports.admin.cols.permissions') }}</th>
                            <th>{{ __('reports.admin.cols.requires') }}</th>
                            <th>{{ __('reports.admin.cols.formats') }}</th>
                            <th>{{ __('reports.admin.cols.offline') }}</th>
                            <th class="!text-right">{{ __('reports.admin.cols.businesses') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($catalogue as $e)
                            <tr>
                                <td>
                                    <span class="block font-medium">@if (! empty($e['doc_id']))<span class="text-gray-500">{{ $e['doc_id'] }}</span> @endif{{ $en ? $e['label_en'] : $e['label_bn'] }}</span>
                                    <span class="block font-mono text-xs text-gray-500">{{ $e['key'] }}</span>
                                </td>
                                <td class="text-xs">
                                    {{ __('reports.admin.types.'.($e['type'] === 'card' ? 'card' : $e['kind'])) }}<br>
                                    <span class="text-gray-500">{{ $e['type'] === 'card' ? $e['widget'] : $e['scope'].' · '.ReportSettings::groupLabel((string) $e['group']) }}</span>
                                </td>
                                <td class="font-mono text-xs">
                                    {{ $e['permission'] ?? __('reports.admin.any_member') }}
                                    @if ($e['money_permission'])<br><span class="text-gray-500">৳ {{ $e['money_permission'] }}</span>@endif
                                    @if ($e['export_permission'])<br><span class="text-gray-500">⇩ {{ $e['export_permission'] }}</span>@endif
                                </td>
                                <td class="font-mono text-xs">{{ $e['module'] }}@foreach ((array) $e['requires_modules'] as $m)<br>{{ $m }}@endforeach</td>
                                <td class="text-xs">{{ implode(', ', (array) ($e['formats'] ?? [])) ?: $dash }}</td>
                                <td class="text-xs">{{ __('reports.admin.offline.'.$e['offline']) }}</td>
                                <td class="text-right">{{ $e['businesses_on'] === null ? $dash : Display::number($e['businesses_on']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.admin>
