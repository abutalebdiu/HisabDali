<?php

namespace App\Modules\FurnitureOrders\Controllers;

use App\Modules\FurnitureOrders\Support\FurnitureException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Sales\Support\SalesException;
use App\Modules\Sales\Support\SalesForms;
use App\Support\Access\Access;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Does it, or goes back to the page (and its form) with the words of what was refused. For the pages of orders for furniture. Added by hand (batch 42). */
trait RefusesFurniture
{
    /** @param Closure(): Response $do */
    protected function doing(Closure $do): Response
    {
        try {
            return $do();
        } catch (FurnitureException|SalesException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
            // Who takes money but sees no sums is not told what is left.
            $e instanceof FurnitureException && $e->reason === 'over_left' && ! Access::allows('commerce.furniture.money.view') && $words = (string) __('furniture_orders.errors.over_hidden');
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            return SalesForms::refused($e);
        }

        $field = ['bill_discount_value' => 'discount_value', 'items' => 'form', 'lines' => 'form', 'payments' => 'paid', 'voucher_date' => 'billed_on'][$field] ?? $field;

        return back()->withInput(request()->except(['photos']))->withErrors([$field => $words])->with('error', $words);
    }

    /** One key for one form, also after it came back. */
    protected function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }
}
