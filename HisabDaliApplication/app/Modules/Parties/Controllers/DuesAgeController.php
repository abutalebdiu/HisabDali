<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Support\DuesAge;
use App\Support\Access\CurrentBusiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * M10.06 Dues age list "বাকির বয়স" (SRS R1 Part 7 §7.2, BR-M10.06-03):
 * customers who owe on 1100 split into 0–30, 31–60, 61–90 and over 90
 * days, oldest first, with the late mark (age above credit_days) and the
 * over-limit mark. Read only. Written by hand (a report, no CRUD table).
 */
class DuesAgeController extends Controller
{
    public function index(Request $request): View
    {
        $today = now('Asia/Dhaka')->toDateString();
        $asOf = (string) $request->query('as_of', $today);
        // as_of: a date not after today (BR-DATE-01); anything else falls back to today.
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $asOf) || $asOf > $today || $asOf < '2000-01-01') {
            $asOf = $today;
        }

        $buckets = array_values(array_intersect((array) $request->query('bucket', []), DuesAge::BUCKETS));
        $q = mb_substr(trim((string) $request->query('q', '')), 0, 50);

        return view('parties::dues_age.index', [
            'list' => DuesAge::list((string) CurrentBusiness::id(), $asOf, $buckets, $q),
            'asOf' => $asOf,
            'today' => $today,
            'buckets' => $buckets,
            'q' => $q,
        ]);
    }
}
