{{-- M01.07 An article text rendered from its allowed markup (added by hand). $html is already escaped by HelpMarkup::html (Policies Markdown). $tone: indigo (admin) or emerald (panel). --}}
@php $tone = $tone ?? 'emerald'; @endphp
<div @class([
    'text-sm leading-relaxed text-gray-800 break-words [&_h2]:mt-5 [&_h2]:text-base [&_h2]:font-semibold [&_h2]:text-gray-900 [&_h2:first-child]:mt-0 [&_h3]:mt-4 [&_h3]:font-semibold [&_p]:mt-2 [&_ul]:mt-2 [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:mt-2 [&_ol]:list-decimal [&_ol]:pl-5 [&_li]:mt-1 [&_a]:underline',
    '[&_a]:text-indigo-700' => $tone === 'indigo',
    '[&_a]:text-emerald-700' => $tone !== 'indigo',
])>
    {!! $html !!}
</div>
