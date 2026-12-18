<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ResolveSessionToken;
use App\Http\Requests\Api\StoreAssetRequest;
use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Services\AssetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;

class AssetController extends Controller
{
    /**
     * This session's uploads, so the editor can resolve asset codes to URLs.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return AssetResource::collection(
            Asset::query()->where('session_token', ResolveSessionToken::of($request))->orderBy('id')->get(),
        );
    }

    public function store(StoreAssetRequest $request, AssetService $assets): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');

        $asset = $assets->store($file, ResolveSessionToken::of($request), $request->user()?->id);

        return AssetResource::make($asset)->response()->setStatusCode(201);
    }

    public function destroy(Request $request, string $assetCode): Response
    {
        $asset = Asset::where('asset_code', $assetCode)->first();

        if (!$asset || $asset->session_token !== ResolveSessionToken::of($request)) {
            return response('Not found', 404);
        }

        $asset->delete();

        return response('', 204);
    }
}
