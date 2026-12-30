<?php

namespace App\Modules\MedGoods\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\MedGoods\Support\BrandSearch;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M83.01 "By generic": brand, generic or company, and what else the shop has of the same generic. Written by hand (batch 46): a search, no list to add to. */
class MedSearchController extends Controller
{
    public function __invoke(Request $request): View
    {
        $q = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '';

        return view('med_goods::med_goods.search', ['q' => $q, 'groups' => $q === '' ? [] : BrandSearch::look(CurrentBusiness::get(), $q)]);
    }
}
