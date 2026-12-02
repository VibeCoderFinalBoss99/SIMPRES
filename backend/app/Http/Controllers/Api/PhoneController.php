<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\WhatsApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pegawai mengisi sendiri nomor WhatsApp-nya (untuk kode lupa kata sandi) dari menu Pengaturan aplikasi.
 * Hanya bisa saat sudah login, supaya orang lain tidak bisa mengganti nomor tujuan kode milik akun pegawai.
 */
class PhoneController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $request->validate(['phone' => ['required', 'string', 'max:20']], [
            'phone.required' => 'Isi nomor WhatsApp Anda.',
        ]);

        $phone = WhatsApp::normalize($request->phone);
        if (! $phone) {
            return response()->json([
                'message' => 'Nomor WhatsApp tidak valid. Contoh: 0812 3456 7890.',
                'errors' => ['phone' => ['Nomor WhatsApp tidak valid. Contoh: 0812 3456 7890.']],
            ], 422);
        }

        $user = $request->user();
        $user->update(['phone' => '0'.substr($phone, 2)]);

        return response()->json([
            'message' => 'Nomor WhatsApp disimpan. Kode lupa kata sandi bisa dikirim ke nomor ini.',
            'user' => new UserResource($user->load('workLocation')),
        ]);
    }
}
