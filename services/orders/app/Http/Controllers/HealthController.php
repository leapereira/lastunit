<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use PDOException;
use Symfony\Component\HttpFoundation\Response;

class HealthController extends Controller
{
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
