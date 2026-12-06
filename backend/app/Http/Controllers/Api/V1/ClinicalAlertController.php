<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Clinical\Services\ClinicalAlertService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Clinical\ClinicalAlertsRequest;
use Illuminate\Http\JsonResponse;

class ClinicalAlertController extends Controller
{
    public function index(ClinicalAlertsRequest $request, ClinicalAlertService $alerts): JsonResponse
    {
        $episodeId = $request->validated('episodio_id');

        return response()->json([
            'data' => $alerts->forHospital(
                (int) $request->route('hospital'),
                $request->user(),
                $episodeId === null ? null : (int) $episodeId,
            ),
        ]);
    }
}
