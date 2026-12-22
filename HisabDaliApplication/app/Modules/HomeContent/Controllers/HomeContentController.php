<?php

namespace App\Modules\HomeContent\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\ShopController;
use App\Modules\HomeContent\Models\HomeFaq;
use App\Modules\HomeContent\Requests\HomeContentRequest;
use App\Modules\HomeContent\Support\HomeContent;
use App\Support\Site\ShopCategories;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** M24.06 The front pages (/admin/home_content): what stands there, a look before it goes live, and back to the start. Added by hand (batch 15). */
class HomeContentController extends Controller
{
    /** The form shows the try-out after a look at it, so nothing typed is lost. */
    public function index(Request $request): View
    {
        return view('home_content::content.edit', [
            'content' => $request->boolean('draft') ? HomeContent::draft() : HomeContent::all(),
            'isDraft' => $request->boolean('draft'),
            'changed' => HomeContent::isChanged(),
            'categories' => ShopCategories::all(),
            'faqs' => HomeFaq::query()->where('is_active', true)->count(),
        ]);
    }

    public function update(HomeContentRequest $request): RedirectResponse
    {
        // "দেখে নিন": kept apart, only this admin's preview uses it.
        if (in_array($page = $request->input('look'), HomeContent::PAGES, true)) {
            HomeContent::keepDraft($request->content());

            return redirect()->route('admin.home_content.preview', $page);
        }

        HomeContent::save($request->content());

        return redirect()->route('admin.home_content.index')->with('success', __('home_content.saved'));
    }

    public function preview(string $page): Response
    {
        $html = HomeContent::withDraft(fn () => ($page === 'shop' ? app(ShopController::class)->index() : app(PageController::class)->home())->render());

        $bar = view('home_content::partials.preview_bar', ['page' => $page])->render();

        return response(preg_replace_callback('/<body[^>]*>/', fn ($m) => $m[0].$bar, $html, 1))->header('Cache-Control', 'no-store, private')->header('X-Robots-Tag', 'noindex');
    }

    public function reset(): RedirectResponse
    {
        HomeContent::reset();

        return redirect()->route('admin.home_content.index')->with('success', __('home_content.back'));
    }
}
