<?php

namespace App\Modules\HotelBills\Controllers;

use App\Modules\HotelRooms\Support\HotelException;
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

/** Does it, or goes back to the form with the words of what was refused. Added by hand (batch 41). */
trait RefusesBill
{
    /** @param Closure(): Response $do */
    protected function doing(Closure $do): Response
    {
        try {
            return $do();
        } catch (HotelException|SalesException $e) {
            [$field, $words] = [$e->field, self::plain($e)];
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            return SalesForms::refused($e);
        }

        $field = ['bill_discount_value' => 'discount_value', 'items' => 'form', 'payments' => 'paid', 'voucher_date' => 'day'][$field] ?? $field;

        return back()->withInput()->withErrors([$field => $words])->with('error', $words);
    }

    /** The words on a credit limit say what the guest owes: the kitchen, which sees no sum of a guest, hears only that it is reached. */
    private static function plain(HotelException|SalesException $e): string
    {
        $credit = $e instanceof SalesException && in_array($e->reason, ['credit_limit_blocked', 'credit_limit_reason'], true);

        return $credit && ! Access::allows('service.hotel.bill.view') ? (string) __('hotel_bills.errors.'.$e->reason) : $e->userMessage();
    }

    protected function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }
}
