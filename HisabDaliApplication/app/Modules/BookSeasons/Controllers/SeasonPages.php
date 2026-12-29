<?php

namespace App\Modules\BookSeasons\Controllers;

use App\Modules\BookGoods\Models\BookGood;
use App\Modules\BookGoods\Support\BookShelf;
use App\Modules\BookSeasons\Support\SeasonException;
use App\Modules\Reports\Support\ReportAccess;
use App\Modules\Reports\Support\ReportRegistry;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** M66.04 What the pages of the season and of returns share: a refusal in plain words, files, filters of goods. Added by hand (batch 40). */
trait SeasonPages
{
    private function doing(Closure $do, ?string $to = null): RedirectResponse
    {
        try {
            return $do();
        } catch (SeasonException $e) {
            return ($to === null ? back() : redirect($to))->withInput()->withErrors([$e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e) ?? throw $e;

            return ($to === null ? back() : redirect($to))->withInput()->with('error', $message);
        }
    }

    /** @return list<string> */
    private function formats(string $key, Request $request): array
    {
        return ReportAccess::exportFormats(CurrentBusiness::get(), $request->user(), ReportRegistry::find($key));
    }

    /** What the address asks to have as a file; "" when it is only a page. */
    private function export(Request $request): string
    {
        return is_string($request->query('export')) ? $request->query('export') : '';
    }

    /** Words of the filters that BookShelf::query() knows. @return array{q: string, kind: string, class: string, publisher: string} */
    private function filters(Request $request): array
    {
        $text = fn (string $key) => is_string($request->input($key)) ? mb_substr(trim($request->input($key)), 0, 100) : '';
        $one = fn (string $key, array $of) => in_array($text($key), $of, true) ? $text($key) : '';

        return ['q' => $text('q'), 'kind' => $one('kind', BookGood::KINDS), 'class' => $one('class', BookGood::CLASSES), 'publisher' => $one('publisher', BookShelf::written(CurrentBusiness::get(), 'publisher'))];
    }
}
