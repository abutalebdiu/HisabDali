<?php

namespace App\Modules\VetAnimals\Controllers;

use App\Models\Business;
use App\Modules\Parties\Models\Party;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use App\Modules\TailorMeasures\Support\TailorException;
use App\Modules\VetAnimals\Support\VetException;
use App\Support\Access\CurrentBusiness;
use App\Support\BanglaInput;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** What the pages of a vet clinic share. Added by hand (batch 45). */
trait VetPages
{
    private static function business(): Business
    {
        $business = CurrentBusiness::get();
        assert($business instanceof Business);

        return $business;
    }

    /** Does it, or goes back to the page (and its form) with the words of what was refused. @param Closure(): RedirectResponse $do */
    private function doing(Closure $do): RedirectResponse
    {
        try {
            return $do();
        } catch (VetException|SalesException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
        } catch (TailorException $e) {
            // The owner (TailorMeasures\Support\Customers).
            [$field, $words] = [['name' => 'owner_name', 'mobile' => 'owner_mobile'][$e->field] ?? $e->field, $e->userMessage()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            return SalesForms::refused($e);
        }

        $field = ['bill_discount_value' => 'discount_value', 'payments' => 'amount'][$field] ?? $field;

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }

    /** A day of the address, or null when it is none. */
    private static function dayAsked(Request $request, string $key = 'day'): ?string
    {
        $day = (string) BanglaInput::digits(is_string($request->query($key)) ? $request->query($key) : '');

        return preg_match('/^20\d\d-\d\d-\d\d$/', $day) === 1 && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4)) ? $day : null;
    }

    private static function word(Request $request, string $key = 'q'): string
    {
        return is_string($request->query($key)) ? mb_substr(trim($request->query($key)), 0, 60) : '';
    }

    private static function party(mixed $id): ?Party
    {
        return is_string($id) && Str::isUuid($id) ? Party::query()->where('status', Party::ACTIVE)->find($id) : null;
    }

    /** Whoever is typed on the refused form keeps the key of the form. */
    private static function formKey(): string
    {
        return is_string(old('form_key')) && Str::isUuid(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }
}
