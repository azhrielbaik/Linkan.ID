<?php

namespace App\Http\Controllers\AdminSeller\Microsite;

use App\Http\Controllers\Controller;
use App\Models\Appearance;
use App\Models\DigitalProduct;
use App\Services\AdminSeller\MicrositeElementManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ElementVisibilityController extends Controller
{
    public function __construct(
        protected MicrositeElementManager $elementManager
    ) {}

    public function toggle(Request $request): JsonResponse
    {
        $request->validate([
            'element_type' => 'required|string|in:image,divider,text,video,social,digitalproduct',
            'element_id' => 'required|integer',
            'is_active' => 'required|boolean',
            'appearance_id' => 'required_if:element_type,digitalproduct|nullable|integer',
        ]);

        if ($request->element_type === 'digitalproduct') {
            $userId = (int) Auth::id();
            $appearance = Appearance::where('id', (int) $request->appearance_id)
                ->where('user_id', $userId)
                ->first();
            $product = DigitalProduct::where('id', (int) $request->element_id)
                ->where('user_id', $userId)
                ->first();

            if (! $appearance || ! $product) {
                return response()->json(['success' => false, 'message' => 'Element not found or unauthorized'], 404);
            }

            $appearance->attachDigitalProductPivot($product->id);

            DB::table('appearance_product')
                ->where('appearance_id', $appearance->id)
                ->where('digital_product_id', $product->id)
                ->update([
                    'is_visible' => (bool) $request->is_active,
                    'updated_at' => now(),
                ]);

            return response()->json([
                'success' => true,
                'scope' => 'local',
                'appearance_id' => $appearance->id,
                'product_id' => $product->id,
                'is_visible' => (bool) $request->is_active,
            ]);
        }

        $success = $this->elementManager->toggleVisibility(
            $request->element_type,
            (int) $request->element_id,
            (int) Auth::id(),
            (bool) $request->is_active
        );

        if (! $success) {
            return response()->json(['success' => false, 'message' => 'Element not found or unauthorized'], 404);
        }

        return response()->json(['success' => true]);
    }
}
