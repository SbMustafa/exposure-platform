<?php

namespace App\Http\Controllers;

use App\Support\ProofOfWork;
use Illuminate\Http\JsonResponse;

class AntiBotController extends Controller
{
    public function __invoke(ProofOfWork $pow): JsonResponse
    {
        return response()->json($pow->issue())->header('Cache-Control', 'no-store');
    }
}
