<?php

namespace App\Http\Middleware;

use App\Domain\PatientRegistry\Services\PatientRegistryAuthorizationService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureHospitalPermission
{
    public function __construct(
        private readonly PatientRegistryAuthorizationService $authorization,
    ) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $hospital = $request->route('hospital');

        abort_unless(is_string($hospital) && ctype_digit($hospital), 404);
        abort_unless(
            $request->user() !== null
                && $this->authorization->allows($request->user(), (int) $hospital, $permission),
            403,
        );

        $request->attributes->set('authorized_hospital_id', (int) $hospital);

        return $next($request);
    }
}
