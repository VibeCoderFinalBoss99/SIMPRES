<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckInRequest extends FormRequest
{
    public const PHOTO_REQUIRED = 'Absen wajib dengan foto wajah. Ambil foto dengan kamera depan lalu kirim lagi. '
        .'Jika kamera tidak terbuka, perbarui aplikasi SIMPRES ke versi terbaru.';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['required', 'numeric', 'min:0'],
            'is_mock' => ['required', 'boolean'],
            // Foto wajah (selfie) bukti kehadiran, wajib setiap absen supaya tidak bisa titip absen.
            'photo' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:4096'],
            'is_emulator' => ['nullable', 'boolean'],
            'client_uuid' => ['nullable', 'uuid'],
            'device_info' => ['nullable', 'string', 'max:255'],
            // offline = dikirim dari antrean HP saat sinyal kembali.
            'source' => ['nullable', 'in:online,offline'],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => self::PHOTO_REQUIRED,
        ];
    }
}
