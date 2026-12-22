<?php

namespace App\Modules\AdChats\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AdChats\Support\SavedAds;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** M80.05 The ads a person keeps (/account/saved_ads). Added by hand (batch 20). */
class SavedAdController extends Controller
{
    public function index(Request $request): View
    {
        return view('ad_chats::site.saved', ['saves' => SavedAds::list($request->user())]);
    }
}
