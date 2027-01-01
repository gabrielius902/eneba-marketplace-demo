<?php

namespace App\Http\Controllers;

use App\Actions\CompleteCheckout;
use App\Actions\PurchaseLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutController
{
    public function __invoke(Request $request, CompleteCheckout $checkout): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|uuid',
            'outcome' => 'required|in:approve,decline',
            'user_id' => 'missing',
            'buyer_id' => 'missing',
            'items' => 'required|array|list|min:1|max:'.PurchaseLimits::TOTAL,
            'items.*' => 'array:offer_id,quantity,price',
            'items.*.offer_id' => 'required|integer|min:1|distinct',
            'items.*.quantity' => 'required|integer|between:1,'.PurchaseLimits::PER_OFFER,
            'items.*.price' => 'required|integer|between:1,2147483647',
        ]);

        $result = $checkout->run($request->user()->id, $data, $request->session()->get('cart', []));
        if ($result === null) {
            return response()->json(['message' => 'Simulated payment declined. Your cart is unchanged.'], 402);
        }

        // A replay must not clear a new cart assembled after the original purchase.
        if ($result['created']) {
            $request->session()->forget('cart');
        }

        return response()->json(['id' => $result['id']], $result['created'] ? 201 : 200);
    }
}
