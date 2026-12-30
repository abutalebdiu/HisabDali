<?php

namespace App\Modules\Parties\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Parties\Models\Party;
use App\Modules\Parties\Support\PartiesSettings;
use App\Support\BanglaInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whose number is this? The lists on the forms hold only the last digits of
 * a mobile, so a whole number (or its last digits, in English or Bangla) is
 * asked here: parties::partials.find_by_mobile puts the answer in the list.
 * An answer holds ids and the name with the last digits, never a number.
 * Added by hand (batch 51).
 */
class PartyFindController extends Controller
{
    /** Who fills a form with such a list (any one of them). */
    public const KEYS = [
        'core.party.party.view', 'core.sales.sale.create', 'core.sales.collection.create', 'core.sales.quotation.create', 'core.sales.quotation.update',
        'core.sales.price_list.update', 'commerce.pos.sale.create', 'core.purchase.purchase.create', 'core.purchase.supplier_payment.create',
        'core.ledger.cheque.create', 'core.ledger.cheque.update', 'core.ledger.staff.advance',
    ];

    public function find(Request $request): JsonResponse
    {
        $text = is_string($request->query('mobile')) ? $request->query('mobile') : '';
        $digits = (string) preg_replace('/^(?:00)?88(?=01\d{9}$)/', '', (string) preg_replace('/\D/', '', BanglaInput::digits($text)));
        $most = (int) PartiesSettings::get('find_most');

        // Only the last four digits, which the list shows anyway, or the whole number decide. A piece in between is read as its last four:
        // else whoever may not see numbers finds the hidden digits out one by one.
        $digits = preg_match('/^1\d{9}$/', $digits) === 1 ? '0'.$digits : $digits;
        $sought = strlen($digits) === 11 ? $digits : substr($digits, -4);

        $parties = strlen($digits) < (int) PartiesSettings::get('find_min_digits') || strlen($digits) > 11 ? collect()
            : Party::query()->pickable()->where('mobile', 'like', '%'.$sought)->orderBy('name')->limit($most)->get(['id', 'name', 'mobile']);

        return response()->json(['parties' => $parties->map(fn (Party $p) => ['id' => (string) $p->getKey(), 'label' => $p->name.$p->mobileHint()])->values()])
            ->header('Cache-Control', 'no-store, private');
    }
}
