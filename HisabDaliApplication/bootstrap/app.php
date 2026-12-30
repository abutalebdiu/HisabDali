<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // M26.03: trace id and one structured log line per request.
        $middleware->web(prepend: [\App\Modules\SystemHealth\Middleware\RequestLog::class]);

        // Page language from the language switch (session), after the session starts.
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            // A temporary password from the owner must be changed first (BN-08).
            \App\Http\Middleware\RequirePasswordChange::class,
            // M26.04 (batch 49): new terms, the age and a guardian's permission, before the account and the panel open.
            \App\Modules\Privacy\Middleware\AskFirst::class,
            // M26.05 (batch 18): security headers, and the shop's door before launch.
            \App\Modules\LaunchReview\Middleware\SecurityHeaders::class,
            \App\Modules\LaunchReview\Middleware\ShopDoorGuard::class,
        ]);

        // Panel and admin access (M02.03, M24.01).
        $middleware->alias([
            // "throttle:n,1" counts each page for itself, not all pages of a person together (batch 22).
            'throttle' => \App\Http\Middleware\ThrottleEachPage::class,
            'permission' => \App\Http\Middleware\CheckPermission::class,
            'business' => \App\Http\Middleware\OpenBusiness::class,
            'admin.access' => \App\Http\Middleware\AdminAccess::class,
            // M31.04 / M25: module switch, sync API guard, web idempotency key.
            'module' => \App\Modules\Sync\Middleware\RequireModule::class,
            // Batch 31: pages shared by a mosque, an association, a building and a club.
            'community' => \App\Modules\CommunityPeople\Middleware\CommunityPermission::class,
            'sync.api' => \App\Modules\Sync\Middleware\SyncApiGuard::class,
            // M01.01 (batch 19): the account's number is proved by a code.
            'mobile.proved' => \App\Http\Middleware\MobileProved::class,
            'idempotent' => \App\Modules\Sync\Middleware\IdempotentRequest::class,
        ]);

        // Open the business before route records are looked up, so a staff or
        // role link from another business finds nothing (M02.04).
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\OpenBusiness::class,
        );

        // Not signed in: admin pages go to the admin sign-in, the rest to the site sign-in.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.login') : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('admin', 'admin/*') ? route('admin.home') : route('panel.home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never keep a password in the session's old input, the owner's temporary one included.
        $exceptions->dontFlash($secret = ['current_password', 'password', 'password_confirmation', 'temp_password', 'temp_password_confirmation', 'nid', 'nid_no', 'api_key', 'care_text', 'passport', 'visa', 'hajj_prereg', 'hajj_tracking', 'health_note']);

        // A list sent for a single box, or a word for a list, does not come back into the form (batch 33).
        $exceptions->render(fn (\Illuminate\Validation\ValidationException $e, Request $request) => \App\Support\OldInput::tidy($e, $request));

        // A list in the address where the page reads one word, ?q[x]=1 (batch 50): the same page without it, and nothing in the fault log.
        $exceptions->dontReportWhen(fn (\Throwable $e) => \App\Support\OddQuery::isItsFault($e));
        $exceptions->render(fn (\Throwable $e, Request $request) => \App\Support\OddQuery::answer($e, $request));

        // Two people pressed at the same moment and the database ended one of the two (batch 48): back to the page with a calm sentence, whatever module it was.
        $exceptions->render(fn (\Throwable $e, Request $request) => \App\Modules\Ledger\Support\BooksLock::isBusy($e) && ! $request->isMethodSafe() && ! $request->is('api/*') && ! $request->expectsJson()
            ? back()->withInput(\Illuminate\Support\Arr::except($request->input(), $secret))->with('error', __('vouchers.errors.busy')) : null);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
