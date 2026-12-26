<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Values for pick lists: the user's customers and the payment methods. */
class LookupController extends Controller
{
    public function completions(Request $request): JsonResponse
    {
        $customers = DB::table('customer')
            ->where('user_id', $request->user()->id)
            ->select('id as value', 'name as label')
            ->orderByDesc('archive')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => [
            'customerNames' => $customers,
            'methods' => [
                ['value' => 'Cash', 'label' => 'Cash'],
                ['value' => 'Card', 'label' => 'Card'],
                ['value' => 'Check', 'label' => 'Check'],
                ['value' => 'Transfer', 'label' => 'Transfer'],
            ],
        ]]);
    }
}
