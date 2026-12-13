{{-- M01.07 PG-D16 tabs: help articles and feedback (added by hand). $current: articles or feedback. --}}
@php use App\Modules\Help\Support\HelpKeys; @endphp
<nav class="flex gap-2 mb-4 border-b border-gray-200" aria-label="{{ __('app_help.menu') }}">
    @allowed(HelpKeys::ARTICLE_VIEW)
        <a href="{{ route('admin.app_help.index') }}" @class(['-mb-px px-3 py-2 text-sm border-b-2', 'border-indigo-600 text-indigo-700 font-medium' => $current === 'articles', 'border-transparent text-gray-600 hover:text-gray-900' => $current !== 'articles'])>{{ __('app_help.title') }}</a>
    @endallowed
    @allowed(HelpKeys::FEEDBACK_VIEW)
        <a href="{{ route('admin.feedback.index') }}" @class(['-mb-px px-3 py-2 text-sm border-b-2', 'border-indigo-600 text-indigo-700 font-medium' => $current === 'feedback', 'border-transparent text-gray-600 hover:text-gray-900' => $current !== 'feedback'])>{{ __('feedback.title') }}</a>
    @endallowed
</nav>
