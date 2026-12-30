<?php

namespace App\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * A page opened with a list where it reads one word (?q[x]=1, ?status[]=a):
 * no link or form of ours does it, only an address made by hand or by a
 * program that tries doors. The page breaks on it; instead of an error the
 * visitor then gets the same page without the lists in its address.
 *
 * It works from the fault and not from a list of names: a page that does
 * read lists (tick boxes in a filter) never comes here, and a name can be a
 * list on one page and one word on the next. Used in one place, by
 * bootstrap/app.php, for every page and look-up that is only read. The new
 * address holds no list, so there is no second round.
 *
 * A list that comes from a page of our own (the tick boxes of a filter) is no
 * made-up address: when that breaks it is our fault, and it stays one, for the
 * person and in the fault log. A program is told that its question was wrong
 * and never gets the answer to another one.
 *
 * Added by hand (batch 50).
 */
final class OddQuery
{
    /** The page without the lists, or null: then the usual answer to the fault follows. */
    public static function answer(Throwable $e, Request $request): RedirectResponse|JsonResponse|null
    {
        if (! self::hasLists($request) || $e instanceof HttpExceptionInterface || $e instanceof HttpResponseException || $e instanceof AuthenticationException || $e instanceof ValidationException) {
            return null;
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return self::isItsFault($e) ? response()->json(['message' => 'Bad Request'], 400) : null;
        }

        $rest = array_filter($request->query->all(), fn (mixed $value) => ! is_array($value));

        return redirect()->to($request->url().($rest === [] ? '' : '?'.http_build_query($rest)));
    }

    /** Nothing for the fault log: PHP says itself that a list stood where one word was read. Every other fault is written down as before. */
    public static function isItsFault(Throwable $e): bool
    {
        for ($fault = $e; $fault !== null; $fault = $fault->getPrevious()) {
            if (str_contains($fault->getMessage(), 'Array to string conversion') || ($fault instanceof \TypeError && str_contains($fault->getMessage(), 'array given'))) {
                return self::hasLists(request());
            }
        }

        return false;
    }

    private static function hasLists(Request $request): bool
    {
        return $request->isMethodSafe() && array_filter($request->query->all(), is_array(...)) !== []
            && ! str_starts_with((string) $request->headers->get('referer').'/', $request->getSchemeAndHttpHost().'/');
    }
}
