<?php

namespace App\Modules\GateBook\Controllers;

use App\Models\Business;
use App\Modules\Flats\Support\FlatException;
use App\Modules\GateBook\Support\TypedVisit;
use App\Support\Access\Access;
use App\Support\Access\CurrentBusiness;
use Closure;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** M50.06 What the pages of the gate book share: a refusal goes back to the form with its words, what was typed goes back encrypted, and no page with names is kept by the browser. Added by hand (batch 51). */
trait GatePages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** @param Closure(): Response $do */
    private function doing(Closure $do, string $back, bool $keep = false): Response
    {
        try {
            return $do();
        } catch (FlatException $e) {
            $to = redirect()->to($back);

            return ($keep ? TypedVisit::keep($to, request()) : $to)->withErrors([$e->field => $e->userMessage()]);
        }
    }

    /** @param array<string, mixed> $data */
    private static function page(string $view, array $data): Response
    {
        return response()->view('gate_book::'.$view, $data + ['may' => self::may()])->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** @return array{setting: bool, create: bool, view: bool, number: bool} */
    private static function may(): array
    {
        return ['setting' => Access::allows('community.building.gate.setting'), 'create' => Access::allows('community.building.visit.create'), 'view' => Access::allows('community.building.visit.view'), 'number' => Access::allows('community.building.visit.number')];
    }

    private static function off(): RedirectResponse
    {
        return redirect()->route('panel.gate_book.index')->withErrors(['form' => __('gate_book.errors.off')]);
    }
}
