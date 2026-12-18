<?php

namespace App\Http\Controllers\Dev;

use App\Models\Design;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class MockDesignController
{
    public function create(Request $request, string $key): RedirectResponse
    {
        // Only available in local/testing
        if (!app()->isLocal()) {
            abort(403, 'Mock designs only available in local mode');
        }

        // Load mock data
        $mockFile = storage_path('mock-api-responses.json');
        if (!file_exists($mockFile)) {
            abort(404, 'Mock API file not found');
        }

        $mockData = json_decode(file_get_contents($mockFile), true);
        if (!isset($mockData[$key])) {
            abort(404, "Mock design '$key' not found in mock-api-responses.json");
        }

        $response = $mockData[$key];

        // Get or create product
        $product = Product::first() ?? Product::create([
            'name_en' => 'Test Product',
            'name_az' => 'Test Product',
            'width_mm' => 90,
            'height_mm' => 50,
            'bleed_mm' => 2,
            'safe_margin_mm' => 4,
        ]);

        // Create session token from current request
        $sessionToken = $request->session()->getId();

        // Create design with mock data
        $design = Design::create([
            'product_id' => $product->id,
            'session_token' => $sessionToken,
            'layout_json' => [
                'schemaVersion' => 2,
                'pages' => $response['pages'] ?? [],
            ],
        ]);

        return redirect("/editor?design={$design->id}");
    }
}
