package com.simpres.app.ui

import android.app.AlertDialog
import android.widget.Toast
import androidx.fragment.app.Fragment
import androidx.lifecycle.lifecycleScope
import com.simpres.app.BuildConfig
import com.simpres.app.R
import com.simpres.app.data.Updater
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

/**
 * Tawaran pembaruan aplikasi, dipakai di Beranda (otomatis) dan Profil (tombol Cek Pembaruan Aplikasi).
 * Unduhan tampil dengan persen; selesai unduh langsung membuka pemasang Android.
 */
object UpdatePrompt {
    /** Dialog "Versi baru tersedia" dengan catatan rilis singkat. */
    fun offer(fragment: Fragment, release: Updater.Release) {
        if (!fragment.isAdded) return
        // Catatan rilis GitHub ditulis dengan Markdown; tanda #, ** dan - dibuang supaya mudah dibaca.
        val notes = release.notes.lines().map { it.replace("**", "").trim().trimStart('#', '*', '-', ' ') }
            .filter { it.isNotBlank() }.joinToString("\n").let { if (it.length > 500) it.take(500) + "…" else it }
        AlertDialog.Builder(fragment.requireContext())
            .setTitle(R.string.update_title)
            .setMessage(fragment.getString(R.string.update_body, release.version, BuildConfig.VERSION_NAME) +
                if (notes.isBlank()) "" else "\n\n$notes")
            .setNegativeButton(R.string.update_later, null)
            .setPositiveButton(R.string.update_download) { _, _ -> download(fragment, release) }
            .show()
    }

    /** Tombol Cek Pembaruan Aplikasi: selalu memberi jawaban (ada versi baru, sudah terbaru, atau gagal). */
    fun checkNow(fragment: Fragment) {
        val ctx = fragment.requireContext()
        val waiting = AlertDialog.Builder(ctx).setMessage(R.string.help_checking).setCancelable(false).show()
        fragment.viewLifecycleOwner.lifecycleScope.launch {
            val release = Updater.latest()
            waiting.dismiss()
            if (!fragment.isAdded) return@launch
            when {
                release == null -> message(fragment, fragment.getString(R.string.help_check_failed))
                Updater.isNewer(release.version) -> offer(fragment, release)
                else -> message(fragment, fragment.getString(R.string.help_up_to_date, BuildConfig.VERSION_NAME))
            }
        }
    }

    private fun message(fragment: Fragment, text: String) {
        AlertDialog.Builder(fragment.requireContext()).setMessage(text).setPositiveButton(android.R.string.ok, null).show()
    }

    private fun download(fragment: Fragment, release: Updater.Release) {
        val ctx = fragment.requireContext().applicationContext
        val id = Updater.download(ctx, release)
        val dialog = AlertDialog.Builder(fragment.requireContext())
            .setTitle(R.string.update_title)
            .setMessage(fragment.getString(R.string.update_downloading, 0))
            .setNegativeButton(R.string.update_hide, null)
            .show()
        fragment.viewLifecycleOwner.lifecycleScope.launch {
            while (true) {
                val p = Updater.progress(ctx, id)
                if (p == -1) {
                    dialog.dismiss()
                    if (fragment.isAdded) message(fragment, fragment.getString(R.string.update_failed))
                    return@launch
                }
                if (p == 100) break
                dialog.setMessage(fragment.getString(R.string.update_downloading, p))
                delay(500)
            }
            dialog.dismiss()
            Toast.makeText(ctx, R.string.update_install_hint, Toast.LENGTH_LONG).show()
            Updater.install(ctx, release.version)
        }
    }
}
