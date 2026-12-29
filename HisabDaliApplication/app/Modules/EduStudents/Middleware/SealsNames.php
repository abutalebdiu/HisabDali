<?php

namespace App\Modules\EduStudents\Middleware;

use App\Support\Security\SensitiveData;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * M73.01, M74.02 A form with names of children that was refused comes back
 * filled in, and so do the lines of a pasted list that have to be mended. The
 * sessions are a plain table: what was typed lies there encrypted and is
 * opened for the next page only. The way of HotelGuests\Support\TypedForm, as
 * one layer around all pages of students, so that no form can forget it.
 * Added by hand (batch 43).
 */
final class SealsNames
{
    private const KEY = 'edu_students.typed';

    /** What the pages of students leave in the session with names in it. */
    private const KEPT = ['_old_input', 'left'];

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $this->open($session);
        $response = $next($request);
        $this->seal($session);

        return $response;
    }

    private function open(Session $session): void
    {
        $kept = $session->get(self::KEY);

        if (! is_string($kept)) {
            return;
        }

        try {
            foreach (array_intersect_key((array) json_decode(SensitiveData::decrypt($kept), true), array_flip(self::KEPT)) as $key => $value) {
                $session->now($key, $value);
            }
        } catch (Throwable) {
            // A key that was changed meanwhile: the form is empty, nothing else.
        }
    }

    /** Only what this request left for the next one. */
    private function seal(Session $session): void
    {
        $fresh = array_intersect(self::KEPT, (array) $session->get('_flash.new', []));
        $typed = array_filter(array_intersect_key($session->all(), array_flip($fresh)));
        $session->forget($fresh);
        $typed === [] || $session->flash(self::KEY, SensitiveData::encrypt((string) json_encode($typed, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)));
    }
}
