<?php

namespace App\Http\Controllers;

use Dedoc\Scramble\Attributes\Response as ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use PDOException;
use Symfony\Component\HttpFoundation\Response;

class HealthController extends Controller
{
    /**
     * Consultar el estado de Pedidos.
     *
     * Comprueba la conexión a PostgreSQL.
     */
    #[ApiResponse(200, 'PostgreSQL está disponible.')]
    #[ApiResponse(503, 'PostgreSQL no está disponible.')]
    public function __invoke(): JsonResponse
    {
        try {
            DB::select('SELECT 1');
        } catch (PDOException) {
            return response()->json(['status' => 'unavailable'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return response()->json(['status' => 'ok']);
    }
}
