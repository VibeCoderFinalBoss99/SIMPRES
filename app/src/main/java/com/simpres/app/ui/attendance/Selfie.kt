package com.simpres.app.ui.attendance

import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.BitmapFactory
import android.graphics.Matrix
import android.media.ExifInterface
import android.net.Uri
import androidx.activity.result.contract.ActivityResultContracts
import androidx.core.content.FileProvider
import java.io.ByteArrayOutputStream
import java.io.File

/**
 * Selfie bukti kehadiran saat absen (bukan pengenalan wajah otomatis).
 *
 * Keamanan di HP:
 * - Foto diambil kamera bawaan ke folder cache aplikasi (tidak masuk Galeri), lalu file aslinya dihapus.
 * - Foto dibuat ulang sebagai JPEG kecil (maks. 720 px), sehingga metadata EXIF seperti lokasi GPS dan
 *   merek HP ikut terbuang. Server membuat ulang sekali lagi.
 */
object Selfie {
    private const val MAX_SIDE = 720

    /** Kamera bawaan dengan permintaan kamera depan (tidak semua HP menurutinya; pegawai bisa membalik kamera). */
    class FrontCamera : ActivityResultContracts.TakePicture() {
        override fun createIntent(context: Context, input: Uri): Intent = super.createIntent(context, input).apply {
            putExtra("android.intent.extras.CAMERA_FACING", 1)
            putExtra("android.intent.extras.LENS_FACING_FRONT", 1)
            putExtra("android.intent.extra.USE_FRONT_CAMERA", true)
        }
    }

    fun file(context: Context): File = File(context.cacheDir, "selfie").apply { mkdirs() }.let { File(it, "selfie.jpg") }

    fun uri(context: Context): Uri =
        FileProvider.getUriForFile(context, context.packageName + ".files", file(context).apply { delete() })

    /** JPEG kecil tanpa EXIF, atau null jika foto tidak ada. File asli selalu dihapus. */
    fun compress(context: Context): ByteArray? {
        val f = file(context)
        if (!f.exists() || f.length() == 0L) return null
        try {
            val bounds = BitmapFactory.Options().apply { inJustDecodeBounds = true }
            BitmapFactory.decodeFile(f.path, bounds)
            var sample = 1
            while (maxOf(bounds.outWidth, bounds.outHeight) / (sample * 2) >= MAX_SIDE) sample *= 2
            val raw = BitmapFactory.decodeFile(f.path, BitmapFactory.Options().apply { inSampleSize = sample })
                ?: return null
            val rotation = when (ExifInterface(f.path).getAttributeInt(ExifInterface.TAG_ORIENTATION, 1)) {
                ExifInterface.ORIENTATION_ROTATE_90 -> 90f
                ExifInterface.ORIENTATION_ROTATE_180 -> 180f
                ExifInterface.ORIENTATION_ROTATE_270 -> 270f
                else -> 0f
            }
            val scale = minOf(1f, MAX_SIDE.toFloat() / maxOf(raw.width, raw.height))
            val matrix = Matrix().apply { postScale(scale, scale); postRotate(rotation) }
            val bmp = Bitmap.createBitmap(raw, 0, 0, raw.width, raw.height, matrix, true)
            return ByteArrayOutputStream().also { bmp.compress(Bitmap.CompressFormat.JPEG, 80, it) }.toByteArray()
        } finally {
            f.delete()
        }
    }
}
