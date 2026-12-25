<?php

namespace App\Modules\RentRepairs\Controllers;

use App\Modules\HomeMoney\Support\Entries;
use App\Modules\Properties\Controllers\RentPages;
use App\Modules\Properties\Support\RentException;
use Closure;
use Illuminate\Http\RedirectResponse;
use Throwable;

/** M55.06 What the pages of repairs, costs and taxes share: a refusal of the books said in words at its field. Added by hand (batch 34). */
trait CostPages
{
    use RentPages;

    /** @param Closure(): RedirectResponse $do */
    private function trying(Closure $do, string $back): RedirectResponse
    {
        return $this->doing(function () use ($do, $back) {
            try {
                return $do();
            } catch (RentException $e) {
                throw $e;
            } catch (Throwable $e) {
                $told = Entries::told($e) ?? throw $e;

                return redirect()->to($back)->withInput(request()->except('photo'))->withErrors([$told[1] === 'day' ? 'day' : 'form' => $told[0]]);
            }
        }, $back, ['photo']);
    }
}
