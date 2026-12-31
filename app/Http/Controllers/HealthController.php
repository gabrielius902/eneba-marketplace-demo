<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use PDOException;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::selectOne('SELECT 1');
        } catch (PDOException) {
            return response()->json(['status' => 'unavailable'], 503);
        }

        return response()->json(['status' => 'ok']);
    }
}
