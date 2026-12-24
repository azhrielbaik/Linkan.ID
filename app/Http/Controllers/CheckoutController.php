<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutDigitalProductRequest;
use App\Http\Requests\StoreTransactionRequest;
use App\Http\Requests\UpdateDigitalProductQtyRequest;
use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Models\PlatformSetting;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CheckoutService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class CheckoutController extends Controller
{
    protected CheckoutService $checkoutService;

    public function __construct(CheckoutService $checkoutService)
    {
        $this->checkoutService = $checkoutService;
    }

    public function show($id)
    {
        $product = DigitalProduct::findOrFail($id);
        $user = $product->user;

        if ($product->is_active === false || $product->is_active === 0) {
            abort(403, 'Produk ini tidak tersedia karena telah dinonaktifkan oleh Admin.');
        }

        if ($user && $user->isSuspended()) {
            abort(403, 'Produk ini tidak tersedia karena akun penjual sedang ditangguhkan.');
        }

        session(["cart.qty.$id" => 1]);

        return view('public.product-detail', compact('product', 'user'));
    }

    public function updateQty(UpdateDigitalProductQtyRequest $request)
    {
        $request->validated();

        $product = DigitalProduct::find($request->product_id);
        if (! $product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        if (! $product->hasEnoughStock((int) $request->qty)) {
            return response()->json([
                'status' => 'error',
                'message' => $this->checkoutService->stockUnavailableMessage($product),
            ], 422);
        }

        session()->put("cart.qty.{$request->product_id}", $request->qty);
        if ($request->has('price')) {
            session()->put("cart.price.{$request->product_id}", $request->price);
        }

        if ($request->filled('from')) {
            $validAlias = $this->resolveValidMicrositeAlias((string) $request->input('from'), $product);
            if ($validAlias) {
                session()->put("cart.from.{$product->id}", $validAlias);
            }
        }

        return response()->json(['status' => 'success']);
    }

    public function checkoutSuccess(Request $request, $id)
    {
        $product = DigitalProduct::findOrFail($id);

        $orderId = $request->query('order_id');
        $transaction = null;
        if ($orderId) {
            $transaction = Transaction::where('order_id', $orderId)->first();
        }

        $micrositeAlias = $this->resolveBackToHomeAlias($request, $product);
        $micrositeUrl = route('public.profile', ['username' => $micrositeAlias]);

        return view('public.checkout-success', compact('product', 'transaction', 'micrositeUrl'));
    }

    public function checkout(CheckoutDigitalProductRequest $request, $id)
    {
        $product = DigitalProduct::findOrFail($id);

        $isCheckoutDisabled = (bool) PlatformSetting::get('disable_checkout', 0);
        $disableCheckoutMessage = PlatformSetting::get('disable_checkout_message')
            ?: 'Layanan checkout sedang dinonaktifkan sementara untuk pemeliharaan sistem. Silakan coba beberapa saat lagi.';

        if ($isCheckoutDisabled && $request->isMethod('post')) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $disableCheckoutMessage,
                ], 403);
            }

            return back()->with('error', $disableCheckoutMessage);
        }

        if ($product->is_active === false || $product->is_active === 0) {
            return back()->with('error', 'Produk tidak dapat dibeli karena telah dinonaktifkan oleh Admin.');
        }

        if ($product->user && $product->user->isSuspended()) {
            return back()->with('error', 'Produk tidak dapat dibeli karena akun penjual sedang ditangguhkan.');
        }

        $qty = $request->isMethod('post')
            ? (int) $request->qty
            : (int) session("cart.qty.$id", 1);

        $sourceMicrosite = $this->resolveValidMicrositeAlias(
            $request->query('from', $request->input('from', session("cart.from.{$product->id}"))),
            $product
        );
        if ($sourceMicrosite) {
            session()->put("cart.from.{$product->id}", $sourceMicrosite);
        }

        if (! $product->hasEnoughStock($qty)) {
            if ($request->isMethod('get') && ! $product->isOutOfStock() && $product->hasStockLimit()) {
                $qty = max(1, (int) $product->quantity);
                session()->put("cart.qty.$id", $qty);
            } else {
                $message = $this->checkoutService->stockUnavailableMessage($product);
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'success' => false,
                        'message' => $message,
                    ], 422);
                }

                return back()->with('error', $message);
            }
        }

        $customPrice = session("cart.price.$id");

        try {
            $checkoutData = $this->checkoutService->generateSnapToken(
                $product,
                $qty,
                $customPrice,
                $request->input('name', 'Guest'),
                $request->input('email', 'guest@example.com')
            );
        } catch (Exception $e) {
            return back()->with('error', 'Gagal membuat pembayaran: '.$e->getMessage());
        }

        $totalPrice = $checkoutData['totalPrice'];
        $itemPrice = $checkoutData['itemPrice'];
        $snapToken = $checkoutData['snapToken'];
        $orderId = $checkoutData['orderId'];

        if ($request->isMethod('post')) {
            $request->validated();

            if ($totalPrice == 0) {
                try {
                    $transaction = $this->checkoutService->storeTransaction([
                        'order_id' => $orderId,
                        'transaction_status' => 'success',
                        'product_id' => $product->id,
                        'buyer_email' => $request->email,
                        'buyer_name' => $request->name,
                        'qty' => $qty,
                        'total_price' => 0,
                    ]);
                } catch (\DomainException $e) {
                    return response()->json([
                        'success' => false,
                        'message' => $e->getMessage(),
                    ], 422);
                }

                $redirectUrl = null;
                $buyerUser = User::where('email', $transaction->buyer_email)->first();
                if ($buyerUser) {
                    $redirectUrl = route('public.profile', ['username' => $buyerUser->username]);
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Produk gratis berhasil didapatkan & email terkirim',
                    'redirect' => $redirectUrl,
                ]);
            }

            return view('public.checkout', [
                'product' => $product,
                'snapToken' => $snapToken,
                'savedQty' => $qty,
                'itemPrice' => $itemPrice,
                'orderId' => $orderId,
                'sourceMicrosite' => $sourceMicrosite,
                'isCheckoutDisabled' => $isCheckoutDisabled,
                'disableCheckoutMessage' => $disableCheckoutMessage,
            ]);
        }

        return view('public.checkout', [
            'product' => $product,
            'snapToken' => $snapToken,
            'savedQty' => $qty,
            'itemPrice' => $itemPrice,
            'orderId' => $orderId,
            'sourceMicrosite' => $sourceMicrosite,
            'isCheckoutDisabled' => $isCheckoutDisabled,
            'disableCheckoutMessage' => $disableCheckoutMessage,
        ]);
    }

    public function midtransCallback(Request $request)
    {
        Log::channel('payment')->info('midtrans_webhook_received', [
            'event' => 'midtrans_webhook_received',
            'order_id' => $request->input('order_id'),
            'transaction_status' => $request->input('transaction_status'),
            'status_code' => $request->input('status_code'),
            'gross_amount' => $request->input('gross_amount'),
            'payment_type' => $request->input('payment_type'),
            'signature_prefix' => substr((string) $request->input('signature_key'), 0, 8).'***',
            'ip_address' => $request->ip(),
        ]);

        try {
            $result = $this->checkoutService->handleCallback();
        } catch (Exception $e) {
            Log::channel('payment')->error('midtrans_webhook_processing_failed', [
                'event' => 'midtrans_webhook_processing_failed',
                'order_id' => $request->input('order_id'),
                'error_message' => $e->getMessage(),
                'exception_class' => get_class($e),
            ]);

            return response()->json(['error' => 'Webhook error'], 400);
        }

        if ($result['status'] === 404) {
            Log::channel('payment')->warning('midtrans_webhook_transaction_not_found', [
                'event' => 'midtrans_webhook_transaction_not_found',
                'order_id' => $request->input('order_id'),
                'status_code' => 404,
            ]);

            return response()->json(['error' => $result['message']], 404);
        }

        Log::channel('payment')->info('midtrans_webhook_processed_successfully', [
            'event' => 'midtrans_webhook_processed_successfully',
            'order_id' => $request->input('order_id'),
            'status_code' => 200,
        ]);

        return response()->json(['message' => $result['message']], 200);
    }

    public function storeTransaction(StoreTransactionRequest $request)
    {
        $data = $request->validated();

        try {
            $transaction = $this->checkoutService->storeTransaction($data);
        } catch (\DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $redirectUrl = null;
        $buyerUser = User::where('email', $transaction->buyer_email)->first();
        if ($buyerUser) {
            $redirectUrl = route('public.profile', ['username' => $buyerUser->username]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Transaction stored & email sent',
            'redirect' => $redirectUrl,
        ]);
    }

    private function resolveBackToHomeAlias(Request $request, DigitalProduct $product): string
    {
        $candidates = [
            $request->query('from'),
            session("cart.from.{$product->id}"),
        ];

        foreach ($candidates as $candidate) {
            $validAlias = $this->resolveValidMicrositeAlias($candidate, $product);
            if ($validAlias) {
                return $validAlias;
            }
        }

        $attachedAppearance = $product->appearances()
            ->where('appearances.user_id', $product->user_id)
            ->first();
        if ($attachedAppearance) {
            return $attachedAppearance->alias;
        }

        $appearances = Appearance::where('user_id', $product->user_id)->get();
        foreach ($appearances as $appearance) {
            if (in_array((int) $product->id, $appearance->getDigitalProductIds(), true)) {
                return $appearance->alias;
            }
        }

        $firstAppearance = $appearances->first();

        return $firstAppearance ? $firstAppearance->alias : ($product->user->username ?? '');
    }

    private function resolveValidMicrositeAlias(mixed $candidateAlias, DigitalProduct $product): ?string
    {
        if (! is_string($candidateAlias)) {
            return null;
        }

        $alias = trim($candidateAlias);
        if ($alias === '') {
            return null;
        }

        $appearance = Appearance::where('user_id', $product->user_id)
            ->where('alias', $alias)
            ->first();

        if (! $appearance) {
            return null;
        }

        $isAttached = $appearance->digitalProducts()
            ->where('digital_products.id', $product->id)
            ->exists()
            || in_array((int) $product->id, $appearance->getDigitalProductIds(), true);

        return $isAttached ? $appearance->alias : null;
    }
}
