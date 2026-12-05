<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Support\ScoreFileErrorResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'account.active' => EnsureAccountIsActive::class,
        ]);
        // Texte d'une zone de texte d'une diapositive (KAN-125) : gardé tel quel, une ligne vide en tête ou un retrait compris
        $middleware->trimStrings(except: ['objects.*.text',]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Partition ouverte dans un nouvel onglet (KAN-100) : ses erreurs en français, en texte simple
        $exceptions->render(fn (HttpException $exception, Request $request) => ScoreFileErrorResponse::for($exception, $request));
    })->create();
