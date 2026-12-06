<?php

use App\Domain\Admissions\Exceptions\AdmissionConflictException;
use App\Domain\Clinical\Exceptions\ClinicalWorkflowException;
use App\Domain\PatientRegistry\Exceptions\PatientIdentityConflictException;
use App\Http\Middleware\EnsureHospitalPermission;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'hospital.permission' => EnsureHospitalPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([
            PatientIdentityConflictException::class,
            AdmissionConflictException::class,
            ClinicalWorkflowException::class,
        ]);
        $exceptions->render(function (AdmissionConflictException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'error' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ], 409);
            }

            return null;
        });
        $exceptions->render(function (ClinicalWorkflowException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'error' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ], 409);
            }

            return null;
        });
        $exceptions->render(function (PatientIdentityConflictException $exception, Request $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'error' => $exception->errorCode,
                    'message' => $exception->getMessage(),
                ], 409);
            }

            return null;
        });
    })->create();
