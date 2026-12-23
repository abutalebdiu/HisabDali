<?php

namespace App\Modules\Livestock\Controllers;

use App\Modules\Assets\Support\AssetRuleException;
use App\Modules\Livestock\Support\LivestockException;
use App\Modules\Lots\Support\LotException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Parties\Models\Party;
use App\Modules\Vouchers\Support\Vouchers;
use App\Support\Access\CurrentBusiness;
use App\Support\Display;
use Closure;
use Illuminate\Http\RedirectResponse;

/** M30.02 What all pages of animals share: a refusal goes back to the form with its words. Added by hand (batch 25). */
trait Refuses
{
    /** @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        $keep = request()->except('photo');

        try {
            return $do();
        } catch (LivestockException $e) {
            return back()->withInput($keep)->withErrors([$e->field => $e->userMessage()]);
        } catch (LotException $e) {
            return back()->withInput($keep)->withErrors(['item_id' => $e->userMessage()]);
        } catch (AssetRuleException|OperationException $e) {
            return back()->withInput($keep)->with('error', $e instanceof OperationException ? $e->text() : $e->getMessage());
        } catch (\Throwable $e) {
            $message = Vouchers::message($e);

            if ($message === null) {
                throw $e;
            }

            return back()->withInput($keep)->with('error', $message);
        }
    }

    /** @return array<string, string> */
    private function parties(): array
    {
        return Party::query()->where('status', Party::ACTIVE)->orderBy('name')->limit(500)->get(['id', 'name', 'mobile'])
            ->mapWithKeys(fn (Party $p) => [(string) $p->getKey() => $p->name.($p->mobile ? ' · '.Display::digits((string) $p->mobileLast4()) : '')])->all();
    }

    private function business(): \App\Models\Business
    {
        return CurrentBusiness::get();
    }
}
