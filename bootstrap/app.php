<?php

use App\Exceptions\ProviderException;
use App\Exceptions\ServiceException;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureApiEntitlement;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\ResolveBranding;
use App\Http\Middleware\SecurityHeaders;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [ResolveBranding::class, EnsureAccountActive::class]);
        $middleware->api(append: [EnsureAccountActive::class]);
        $middleware->append(SecurityHeaders::class);
        // Webmail has its own sign-in page.
        $middleware->redirectGuestsTo(fn ($request) => $request->is('webmail', 'webmail/*') ? route('webmail.login') : route('login'));
        $middleware->alias(['permission' => EnsurePermission::class, 'api.entitled' => EnsureApiEntitlement::class]);
        // Signed-in users who open /login or /register go to their own area.
        $middleware->redirectUsersTo(fn ($request) => $request->user()?->hasPermission('admin.access') ? route('admin') : route('dashboard'));
        $middleware->validateCsrfTokens(except: ['payments/callback/*']);
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $isApi = fn (Request $r) => $r->is('api/*') || $r->expectsJson();
        $exceptions->shouldRenderJsonWhen($isApi);
        // Business-rule rejections (quota, balance, capability off...) are shown to the user, not logged as errors.
        $exceptions->dontReport([ServiceException::class]);

        $exceptions->render(function (ServiceException $e, Request $request) use ($isApi) {
            if ($isApi($request)) {
                return ApiResponse::error($e->errorCode, $e->getMessage(), $e->status);
            }

            return back()->withInput()->withErrors([$e->field => $e->getMessage()]);
        });
        $exceptions->render(function (ProviderException $e, Request $request) use ($isApi) {
            report($e);
            if ($isApi($request)) {
                return ApiResponse::error('provider_error', $e->safeMessage, 502);
            }

            return back()->withInput()->withErrors(['general' => $e->safeMessage]);
        });
        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('validation_failed', $e->getMessage(), 422, $e->errors());
            }
        });
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('unauthenticated', 'Authentication required.', 401);
            }
        });
        $exceptions->render(function (AuthorizationException|AccessDeniedHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('forbidden', 'You are not allowed to perform this action.', 403);
            }
        });
        $exceptions->render(function (ModelNotFoundException|NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('not_found', 'Resource not found.', 404);
            }
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('rate_limited', 'Too many requests. Slow down.', 429);
            }
        });
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*')) {
                return ApiResponse::error('http_error', $e->getMessage() ?: 'Request failed.', $e->getStatusCode());
            }
        });
    })->create();
