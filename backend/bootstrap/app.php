<?php

use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSeller;
use App\Http\Middleware\EnsureSellerOrAdmin;
use App\Http\Middleware\EnsureVerifiedSeller;
use App\Http\Middleware\EnsureVerifiedSellerOrAdmin;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SetLocale::class, HandleInertiaRequests::class]);
        $middleware->api(append: [SetLocale::class]);
        $middleware->alias([
            'role' => EnsureRole::class,
            'active.user' => EnsureActiveUser::class,
            'seller' => EnsureSeller::class,
            'seller.or.admin' => EnsureSellerOrAdmin::class,
            'verified.seller' => EnsureVerifiedSeller::class,
            'verified.seller.or.admin' => EnsureVerifiedSellerOrAdmin::class,
            'admin' => EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return null;
            }

            return Inertia::render('Error', ['status' => 404])->toResponse($request)->setStatusCode(404);
        });
    })->create();

// Hostinger Git deployments replace the application directory. Keep the
// production .env one level above that directory so updates cannot delete it.
$externalEnvironmentPath = dirname(__DIR__, 2);
if (is_file($externalEnvironmentPath.'/.env')) {
    $app->useEnvironmentPath($externalEnvironmentPath);
}

return $app;
