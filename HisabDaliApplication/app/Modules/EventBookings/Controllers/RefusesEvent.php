<?php

namespace App\Modules\EventBookings\Controllers;

use App\Modules\EventBookings\Support\EventException;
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

/** Does it, or goes back to the page (and its form) with the words of what was refused. For the pages of EventBookings and EventMoney. Added by hand (batch 40). */
trait RefusesEvent
{
    /** @param Closure(): Response $do @param string|null $to where the form is, when it is not the page before */
    protected function doing(Closure $do, ?string $to = null): Response
    {
        try {
            return $do();
        } catch (EventException|SalesException $e) {
            [$field, $words] = [$e->field, $e->userMessage()];
            // Who takes money but sees no sums is not told what is left.
            $e instanceof EventException && $e->key === 'event_money.over_left' && ! Access::allows('service.events.money.view') && $words = (string) __('event_money.errors.over_hidden');
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        } catch (ValidationException|HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            $back = SalesForms::refused($e);

            return $to === null ? $back : $back->setTargetUrl($to);
        }

        $field = ['bill_discount_value' => 'discount_value', 'items' => 'form', 'payments' => 'paid', 'voucher_date' => 'billed_on'][$field] ?? $field;

        return ($to === null ? back() : redirect()->to($to))->withInput()->withErrors([$field => $words])->with('error', $words);
    }

    protected function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }
}
