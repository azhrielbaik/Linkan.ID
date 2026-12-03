<?php

namespace App\Http\Controllers\AdminSeller;

use App\Http\Controllers\Controller;
use App\Services\AdminSeller\OrderService;
use App\Services\AdminSeller\PayoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrderController extends Controller
{
    protected $orderService;

    protected $payoutService;

    public function __construct(OrderService $orderService, PayoutService $payoutService)
    {
        $this->orderService = $orderService;
        $this->payoutService = $payoutService;
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        $filters = $request->only(['status', 'date', 'search']);
        $transactions = $this->orderService->getOrders($user->id, $filters);
        $frozenDisputeAmount = $this->payoutService->getFrozenDisputeAmount($user->id);

        return view('admin_seller.features.orders.index', compact('transactions', 'frozenDisputeAmount'));
    }

    public function getOrderDetail($id)
    {
        $user = Auth::user();
        $order = $this->orderService->getOrderDetail($user->id, $id);

        if (! $order) {
            return response()->json(['error' => __('admin.data_not_found')], 404);
        }

        return view('admin_seller.features.orders.partials._detail', compact('order'));
    }

    public function updateTransactionStatus(Request $request, $id)
    {
        try {
            $this->orderService->updateOrderStatus($id, $request->status);

            return response()->json(['success' => true, 'message' => __('admin.order_status_updated')]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
    }
}
