<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaController extends Controller
{
    /**
     * Converts a base64 data:image/... URL into a stored file under storage/app/public/media
     * and returns its /api/media/{filename} URL. Regular URLs or nulls are returned as-is.
     */
    public static function persistImageIfDataUrl(?string $value): ?string
    {
        if (!$value) {
            return $value;
        }

        if (!preg_match('/^data:image\/(png|jpeg|jpg|webp|gif);base64,(.+)$/is', trim($value), $matches)) {
            return $value;
        }

        $ext = strtolower($matches[1]);
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        $binary = base64_decode($matches[2], true);
        if ($binary === false || strlen($binary) === 0) {
            return $value;
        }

        $filename = Str::uuid()->toString() . '.' . $ext;
        Storage::disk('public')->put('media/' . $filename, $binary);

        return '/api/media/' . $filename;
    }

    /**
     * POST /api/media/upload
     * Accepts either multipart 'file' OR 'data_url' string.
     */
    public function upload(Request $request): JsonResponse
    {
        $user = AuthController::resolveUserFromRequest($request);
        if (!$user || $user->is_banned) {
            return response()->json(['message' => 'Faça login para enviar imagens.'], 401);
        }

        if ($request->hasFile('file')) {
            $request->validate([
                'file' => 'required|image|max:5120',
            ]);
            $file = $request->file('file');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $filename = Str::uuid()->toString() . '.' . $ext;
            Storage::disk('public')->putFileAs('media', $file, $filename);

            return response()->json([
                'url' => '/api/media/' . $filename,
            ], 201);
        }

        $validated = $request->validate([
            'data_url' => 'required|string',
        ]);

        $url = self::persistImageIfDataUrl($validated['data_url']);
        if (!$url || str_starts_with($url, 'data:')) {
            return response()->json(['message' => 'Formato de imagem inválido.'], 422);
        }

        return response()->json([
            'url' => $url,
        ], 201);
    }

    /**
     * GET /api/media/{filename}
     */
    public function show(string $filename)
    {
        $safeName = basename($filename);
        $path = 'media/' . $safeName;

        if (!Storage::disk('public')->exists($path)) {
            abort(404);
        }

        return Storage::disk('public')->response($path, $safeName, [
            'Cache-Control' => 'public, max-age=31536000',
        ]);
    }
}
