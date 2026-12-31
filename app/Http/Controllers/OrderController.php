<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController
{
    public function show(Request $request, int $order): JsonResponse
    {
        $purchase = DB::table('orders')->where('user_id', $request->user()->id)
            ->where('id', $order)->where('status', 'completed')
            ->firstOrFail(['id', 'status', 'total', 'created_at']);
        $purchase->items = DB::table('order_items as i')
            ->join('digital_keys as k', 'k.order_item_id', '=', 'i.id')
            ->where('i.order_id', $order)->groupBy('i.id')->orderBy('i.id')
            ->select(['i.title', 'i.seller_name', 'i.quantity', 'i.price'])
            ->selectRaw('json_agg(k.code order by k.id) as keys')
            ->get()->map(function ($line) {
                $line->keys = json_decode($line->keys, true, flags: JSON_THROW_ON_ERROR);

                return $line;
            });

        return response()->json($purchase);
    }

    public function index(Request $request): JsonResponse
    {
        $orders = DB::table('orders')->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'status', 'total', 'created_at']);

        return response()->json($orders);
    }
}
