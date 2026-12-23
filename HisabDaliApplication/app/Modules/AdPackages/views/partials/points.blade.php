{{-- M80.12 What a package or an order of one gives. Needs $of (AdPackage or AdPackageOrder). Added by hand (batch 22). --}}
<ul class="space-y-1 text-sm text-gray-700">
    @foreach ($of->points((int) \App\Modules\Classifieds\Support\AdSettings::get('limit_days')) as $line)<li class="flex gap-2">@include('site.partials.icon', ['name' => 'check', 'class' => 'mt-0.5 h-4 w-4 shrink-0 text-emerald-600']) <span>{{ $line }}</span></li>@endforeach
</ul>
<p class="mt-2 text-xs text-gray-500">{{ $of->holdsFor() }}</p>
