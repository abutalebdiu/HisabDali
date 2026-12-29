<?php

namespace App\Modules\HotelRooms\Controllers;

use App\Modules\HotelRooms\Support\HotelException;
use App\Modules\Operations\Support\OperationException;
use App\Modules\Sales\Support\SalesException;
use Closure;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Does it, or goes back to the page (and its form) with the words of what was refused. For the pages of rooms and bookings of a hotel. Added by hand (batch 41). */
trait RefusesHotel
{
    /** @param Closure(): Response $do @param string|null $to where the form is, when it is not the page before */
    protected function doing(Closure $do, ?string $to = null): Response
    {
        try {
            return $do();
        } catch (HotelException|SalesException $e) {
            // Of the sales only the limit of a discount can come: it belongs to the price of a room.
            [$field, $words] = [$e instanceof HotelException ? $e->field : 'rooms', $e->userMessage()];
        } catch (OperationException $e) {
            [$field, $words] = ['form', $e->text()];
        }

        return ($to === null ? back() : redirect()->to($to))->withInput()->withErrors([$field => $words])->with('error', $words);
    }

    protected function key(): string
    {
        return is_string(old('form_key')) ? old('form_key') : (string) Str::uuid();
    }

    protected function day(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }
}
