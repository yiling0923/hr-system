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
        // a tunnel (ngrok) or a local web server forwards from this computer; trust it so links stay https
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->web(append: [\App\Http\Middleware\ApplyCompanySettings::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // server errors and refused access are written to the audit history as Failed
        $exceptions->stopIgnoring(\Illuminate\Auth\Access\AuthorizationException::class);
        $exceptions->stopIgnoring(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $exceptions->report(function (\Throwable $e) {
            if ($e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Symfony\Component\HttpKernel\Exception\NotFoundHttpException || (app()->runningInConsole() && ! app()->runningUnitTests())) {
                return;
            }
            $code = $e instanceof \Symfony\Component\HttpKernel\Exception\HttpException ? $e->getStatusCode() : ($e instanceof \Illuminate\Auth\Access\AuthorizationException ? 403 : 500);
            if (in_array($code, [401, 419, 429], true)) {
                return;
            }
            $file = str_replace(base_path().DIRECTORY_SEPARATOR, '', (string) $e->getFile());
            \App\Support\Audit::failure($code === 403 ? 'Access Denied' : 'System Error', request()->path(), class_basename($e).': '.$e->getMessage().' ('.$file.':'.$e->getLine().')', $code === 403 ? 'Refused: '.$e->getMessage() : null);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
