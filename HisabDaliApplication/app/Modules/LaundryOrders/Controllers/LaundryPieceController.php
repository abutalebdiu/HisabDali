<?php

namespace App\Modules\LaundryOrders\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\LaundryOrders\Models\LaundryOrder;
use App\Modules\LaundryOrders\Models\LaundryPhoto;
use App\Modules\LaundryOrders\Requests\PhotosRequest;
use App\Modules\LaundryOrders\Support\Orders;
use App\Modules\LaundryOrders\Support\Photos;
use App\Modules\PrintTemplates\Support\PrintLayout;
use App\Modules\LaundryBills\Support\Bills;
use App\Modules\LaundryPrices\Support\LaundrySettings;
use App\Modules\Pos\Support\PosSettings;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** M43.01 Single pieces: found by the tag, notes, tags and receipt on paper, pictures. Added by hand (batch 27). */
class LaundryPieceController extends Controller
{
    use SaysNo;

    /** /panel/laundry_pieces: a tag opens its piece; anything else looks for orders. */
    public function index(Request $request): View
    {
        $business = CurrentBusiness::get();
        $words = mb_substr(trim(is_string($request->query('q')) ? (string) $request->query('q') : ''), 0, 60);
        $isTag = Orders::tag($words) !== null;
        $piece = $isTag ? Orders::byTag($business, $words) : null;

        return view('laundry_orders::pieces.index', [
            'words' => $words, 'isTag' => $isTag, 'piece' => $piece?->load(['order' => fn ($q) => $q->withCount('pieces'), 'line.garment']),
            'orders' => $words === '' || $isTag ? collect() : Orders::search($business, $words)->withCount('pieces')->orderByDesc('serial')->limit(20)->get(),
        ]);
    }

    /** Stains and missing buttons, piece by piece: notes[piece id]. */
    public function notes(Request $request, LaundryOrder $laundryOrder): RedirectResponse
    {
        $notes = $request->validate(['notes' => ['required', 'array', 'max:'.LaundrySettings::get('pieces_max')], 'notes.*' => ['nullable', 'string', 'max:200']], [], ['notes.*' => __('laundry_orders.fields.note')])['notes'];

        return $this->trying(function () use ($notes, $laundryOrder) {
            foreach ($laundryOrder->pieces as $piece) {
                array_key_exists((string) $piece->getKey(), $notes) && Orders::notePiece($piece, $notes[(string) $piece->getKey()]);
            }

            return redirect()->route('panel.laundry_orders.show', $laundryOrder)->with('success', __('laundry_orders.done.notes'));
        });
    }

    /** Small labels with a barcode: no name in full, no mobile. ?size=roll for a label printer, ?piece=… for one. */
    public function tags(Request $request, LaundryOrder $laundryOrder): View
    {
        $pieces = $laundryOrder->pieces()->with('line.work', 'garment')->get();
        $one = is_string($request->query('piece')) ? (string) $request->query('piece') : null;

        return view('laundry_orders::print.tags', ['order' => $laundryOrder, 'business' => CurrentBusiness::get(), 'total' => $pieces->count(), 'pieces' => $one === null ? $pieces : $pieces->where('id', $one)->values(), 'roll' => $request->query('size') === 'roll']);
    }

    /** What the customer takes home, and the same in short for the shop. */
    public function receipt(Request $request, LaundryOrder $laundryOrder): View
    {
        $business = CurrentBusiness::get();
        $paper = in_array($request->query('paper'), PosSettings::papers(), true) ? (string) $request->query('paper') : (string) PosSettings::get('default_paper');
        $layout = PrintLayout::for($business, 'receipt', null, $paper);

        return view('laundry_orders::print.receipt', [
            'layout' => $layout, 'title' => __('laundry_orders.receipt.title', [], $layout['language']), 'docNumber' => (string) $laundryOrder->serial, 'docDate' => PrintLayout::num($layout, $laundryOrder->taken_on->format('d-m-Y')),
            'order' => $laundryOrder->load(['party', 'lines.garment', 'lines.work', 'pieces', 'operation', 'creator:id,name']), 'money' => Bills::figures($laundryOrder), 'terms' => (string) LaundrySettings::of($business)['terms'],
            'paper' => $paper, 'papers' => PosSettings::papers(), 'copies' => $request->query('copies') === '1' ? 1 : 2,
        ]);
    }

    public function addPhotos(PhotosRequest $request, LaundryOrder $laundryOrder): RedirectResponse
    {
        return $this->trying(function () use ($request, $laundryOrder) {
            $n = Photos::add($laundryOrder, (array) $request->file('photos', []), (string) $request->user()->getKey());

            return redirect()->route('panel.laundry_orders.show', $laundryOrder)->with('success', __('laundry_orders.done.photos', ['n' => Display::number($n)]));
        });
    }

    public function photo(LaundryOrder $laundryOrder, string $photo): Response
    {
        return Photos::show($this->own($laundryOrder, $photo));
    }

    public function dropPhoto(LaundryOrder $laundryOrder, string $photo): RedirectResponse
    {
        Photos::remove($this->own($laundryOrder, $photo));

        return redirect()->route('panel.laundry_orders.show', $laundryOrder)->with('success', __('laundry_orders.done.photo_gone'));
    }

    private function own(LaundryOrder $order, string $photo): LaundryPhoto
    {
        return $order->photos()->findOrFail($photo);
    }
}
