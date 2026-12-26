<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureListingsEnabled;
use App\Http\Middleware\EnsurePortalAccount;
use App\Http\Middleware\EnsurePortalCanManage;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ReportLocale;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')->group(__DIR__.'/../routes/portal.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            SetLocale::class,
        ]);
        $middleware->append(SecurityHeaders::class);

        // Redirect a guest to the portal's own login, not the dashboard's,
        // when the guarded route is under /portal — otherwise auth:owner
        // would bounce an unauthenticated owner to the internal team's page.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('portal*')
            ? route('portal.login')
            : route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('portal*')
            ? route('portal.dashboard')
            : route('dashboard'));

        // The API has no session to read a locale from, so it takes the
        // language from the request header instead. Prepended so that a
        // message thrown by throttling or validation is already translated.
        $middleware->api(prepend: [
            SetApiLocale::class,
        ]);
        $middleware->alias([
            'set.locale' => SetLocale::class,
            'user.active' => EnsureUserIsActive::class,
            'report.locale' => ReportLocale::class,
            'listings.enabled' => EnsureListingsEnabled::class,
            'portal.account' => EnsurePortalAccount::class,
            'portal.manage' => EnsurePortalCanManage::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The mobile API must always answer in the documented JSON shape,
        // never an HTML error page or a web redirect.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => __('api.unauthenticated')], 401);
            }

            return null;
        });

        // A form that outlived its session (a tab left open, a sign-out
        // elsewhere) sends the user back with a message instead of a bare 419 page.
        // (Laravel has already wrapped the TokenMismatchException in a 419 by now.)
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            // Livewire answers its own 419s, and JSON callers get the status as is.
            if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException
                || $request->expectsJson() || $request->hasHeader('X-Livewire')) {
                return null;
            }

            // The CSRF check runs before SetLocale, so pick the locale up here.
            app()->setLocale((string) session('locale', 'ar'));

            if ($request->is('portal/*')) {
                return redirect()->route('portal.login')->withErrors(['phone' => __('portal.session_expired')]);
            }

            // Staff: back to the form they sent (the login page by default), typed input kept.
            return redirect()->back(fallback: route('login'))
                ->withInput($request->except(['_token', 'password', 'password_confirmation', 'otp']))
                ->withErrors(['session' => __('auth.session_expired')]);
        });

        // A missing record and a record owned by someone else are both reported
        // as 404, so the API never confirms that another owner's parcel exists.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => __('api.not_found')], 404);
            }

            return null;
        });

        // Anything unhandled is logged in full but answered generically, so a
        // stack trace or SQL fragment never reaches the app — even with
        // APP_DEBUG on. Handling this here keeps controllers free of try/catch.
        $exceptions->render(function (Throwable $e, Request $request) {
            // Validation and auth failures carry their own documented shape and
            // status, so only genuinely unexpected errors are rewritten here.
            $handledElsewhere = $e instanceof HttpExceptionInterface
                || $e instanceof ValidationException
                || $e instanceof AuthenticationException;

            if (! $request->is('api/*') || $handledElsewhere) {
                return null;
            }

            Log::error('Unhandled API exception', [
                'path' => $request->path(),
                'exception' => $e,
            ]);

            return response()->json(['message' => __('api.server_error')], 500);
        });
    })->create();
