<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Persetujuan pegawai untuk selfie saat absen (UU No. 27/2022 tentang Pelindungan Data Pribadi).
 * Setuju: waktu persetujuan dicatat. Menolak atau menarik persetujuan: absen tetap bisa, tanpa foto.
 */
class PhotoConsentController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $request->validate(['agree' => 'required|boolean'], [
            'agree.required' => 'Pilih setuju atau tidak setuju.',
        ]);
        $user = $request->user();
        $user->update(['photo_consent_at' => $request->boolean('agree') ? now() : null]);

        return response()->json([
            'message' => $request->boolean('agree')
                ? 'Terima kasih. Foto wajah akan diambil saat absen.'
                : 'Absen tetap bisa dilakukan tanpa foto wajah.',
            'user' => new UserResource($user->load('workLocation')),
        ]);
    }
}
