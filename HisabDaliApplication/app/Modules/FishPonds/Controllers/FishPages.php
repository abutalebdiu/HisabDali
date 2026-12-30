<?php

namespace App\Modules\FishPonds\Controllers;

use App\Models\Business;
use App\Modules\FishCycles\Support\CycleException;
use App\Modules\FishPonds\Support\PondException;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\LivestockBooks\Support\LivestockBooksException;
use App\Modules\Lots\Support\LotException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M85 What the pages of ponds and cycles share: a refusal goes back to the form, at the field it is about. Added by hand (batch 47). */
trait FishPages
{
    /** @param array<string, string> $fields field of the engine => field of this form */
    private function doing(Closure $do, array $fields = []): RedirectResponse
    {
        try {
            return $do();
        } catch (PondException|CycleException|LivestockException|LivestockBooksException $e) {
            return back()->withInput()->withErrors([$fields[$e->field] ?? $e->field => $e->userMessage()])->with('error', $e->userMessage());
        } catch (LotException $e) {
            return back()->withInput()->with('error', $e->userMessage());
        } catch (OperationException $e) {
            return back()->withInput()->with('error', $e->text());
        } catch (\Throwable $e) {
            // The hatchery (M85.05) refuses with an exception of its own.
            $message = property_exists($e, 'reason') && method_exists($e, 'userMessage') ? $e->userMessage() : Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput()->with('error', $message);
        }
    }

    private function business(): Business
    {
        return CurrentBusiness::get();
    }

    /** Names for a select, with the last digits of the mobile so that two of one name are told apart. @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->pickable()->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }
}
