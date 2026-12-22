<?php

namespace App\Modules\Sync\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

/**
 * FR-M25.05-02 "Push and online create, update and transition shall run the
 * same application service and validation; a phone payload is the online
 * request body". Runs a module's own FormRequest on a payload outside HTTP:
 *
 *     $request = FormRunner::run(PartyRequest::class, $payload, 'POST');
 *     $request->validated();                 // the same rules, Bangla digits, messages
 *     FormRunner::run(PartyRequest::class, $payload, 'PUT', ['party' => $party]);
 *     FormRunner::run(CategoryVoucherRequest::class, $payload, 'POST', [], $user, 'panel.incomes.store'); // a request that reads its route's name
 *
 * The route parameters the request reads ($this->route('party')) are given
 * as $params; the user is the one pushing. Throws the rules'
 * ValidationException when they fail. Added by hand.
 */
final class FormRunner
{
    /**
     * @template T of FormRequest
     *
     * @param  class-string<T>  $class
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $params
     * @return T
     */
    public static function run(string $class, array $data, string $method = 'POST', array $params = [], ?User $user = null, ?string $routeName = null): FormRequest
    {
        $base = Request::create('/sync/form', strtoupper($method), $data, [], [], ['HTTP_ACCEPT' => 'application/json']);

        /** @var FormRequest $request */
        $request = $class::createFrom($base);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $user ?? auth()->user());

        $route = new Route([strtoupper($method)], 'sync/form', $routeName !== null ? ['as' => $routeName] : []);
        $route->parameters = $params;
        $request->setRouteResolver(fn () => $route);

        // A ValidationException goes up as it is: SyncInbox answers it
        // VALIDATION_FAILED with the field errors, or, inside a merge, as a
        // merged_invalid conflict (BR-M25.04-11).
        try {
            $request->validateResolved();
        } catch (AuthorizationException $e) {
            throw new SyncWriteException(SyncErrors::FORBIDDEN, '', [], $e);
        }

        return $request;
    }
}
