package com.simpres.app.data

import android.content.Context
import androidx.work.CoroutineWorker
import androidx.work.ExistingWorkPolicy
import androidx.work.OneTimeWorkRequestBuilder
import androidx.work.WorkManager
import androidx.work.WorkerParameters
import androidx.work.workDataOf
import com.simpres.app.R
import java.time.Duration
import java.time.LocalDate
import java.time.LocalDateTime
import java.time.LocalTime
import java.time.ZoneId
import java.time.ZonedDateTime
import java.util.concurrent.TimeUnit

/**
 * Pengingat absen di HP:
 * - check-in: 15 menit sebelum jam masuk shift, jika belum check-in,
 * - check-out: tepat di jam pulang shift, jika sudah check-in tetapi belum check-out.
 *
 * Waktu pengingat dipasang dari jadwal hari ini (setiap kali Beranda dibuka dan setiap pengecekan berkala).
 * Saat waktunya tiba, status absen dicek ulang ke server supaya pengingat tidak muncul jika sudah absen.
 * Setiap pengingat hanya muncul sekali per tanggal kerja.
 */
object Reminder {
    const val CHECK_IN = "check_in"
    const val CHECK_OUT = "check_out"

    /** Menit sebelum jam masuk untuk pengingat check-in. */
    private const val BEFORE_START_MIN = 15L

    /** Pengingat yang terlambat dipasang (misalnya HP baru menyala) masih ditampilkan sampai batas ini. */
    private const val LATE_LIMIT_MIN = 60L

    private const val PREFS = "simpres_pengingat"

    /** Jadwal di server memakai WITA; dihitung dengan WITA walaupun zona waktu HP salah diatur. */
    private val WITA: ZoneId = ZoneId.of("Asia/Makassar")

    fun plan(context: Context, today: Today) {
        val s = today.schedule
        val start = s?.startTime?.let(::time)
        val end = s?.endTime?.let(::time)
        if (s == null || s.isDayOff || start == null || end == null) return cancel(context)

        val date = LocalDate.parse(today.date)
        val startAt = date.atTime(start)
        val endAt = (if (!end.isAfter(start)) date.plusDays(1) else date).atTime(end) // shift malam selesai besok pagi
        val shift = "${s.shift ?: "Shift"} ${Format.clock(s.startTime)}–${Format.clock(s.endTime)}"

        if (!today.hasCheckedIn) enqueue(context, CHECK_IN, startAt.minusMinutes(BEFORE_START_MIN), today.date, shift, s.startTime)
        else WorkManager.getInstance(context).cancelUniqueWork(work(CHECK_IN))
        if (!today.hasCheckedOut) enqueue(context, CHECK_OUT, endAt, today.date, shift, s.endTime)
        else WorkManager.getInstance(context).cancelUniqueWork(work(CHECK_OUT))
    }

    fun cancel(context: Context) {
        WorkManager.getInstance(context).cancelUniqueWork(work(CHECK_IN))
        WorkManager.getInstance(context).cancelUniqueWork(work(CHECK_OUT))
    }

    private fun enqueue(context: Context, kind: String, at: LocalDateTime, date: String, shift: String, clock: String) {
        val delay = Duration.between(ZonedDateTime.now(WITA), at.atZone(WITA))
        if (delay.toMinutes() < -LATE_LIMIT_MIN || wasShown(context, kind, date)) return
        val request = OneTimeWorkRequestBuilder<ReminderWorker>()
            .setInitialDelay(delay.toMillis().coerceAtLeast(0), TimeUnit.MILLISECONDS)
            .setInputData(workDataOf("kind" to kind, "date" to date, "shift" to shift, "clock" to clock))
            .build()
        // REPLACE: jadwal yang berubah (misalnya roster diganti admin) langsung memperbarui waktu pengingat.
        WorkManager.getInstance(context).enqueueUniqueWork(work(kind), ExistingWorkPolicy.REPLACE, request)
    }

    private fun work(kind: String) = "simpres_pengingat_$kind"

    fun wasShown(context: Context, kind: String, date: String) =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getBoolean("$kind:$date", false)

    fun markShown(context: Context, kind: String, date: String) =
        context.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().putBoolean("$kind:$date", true).apply()

    private fun time(value: String): LocalTime? = runCatching { LocalTime.parse(value.take(5)) }.getOrNull()
}

class ReminderWorker(context: Context, params: WorkerParameters) : CoroutineWorker(context, params) {
    override suspend fun doWork(): Result {
        val ctx = applicationContext
        Session.init(ctx)
        if (!Session.isLoggedIn) return Result.success()
        val kind = inputData.getString("kind") ?: return Result.success()
        val date = inputData.getString("date") ?: return Result.success()
        if (Reminder.wasShown(ctx, kind, date)) return Result.success()

        // Cek ulang ke server. Tanpa internet, pengingat tetap ditampilkan (lebih baik diingatkan daripada lupa).
        val today = (call { today() } as? ApiResult.Ok)?.value?.data
        if (today != null && today.date == date) {
            if (kind == Reminder.CHECK_IN && today.hasCheckedIn) return Result.success()
            if (kind == Reminder.CHECK_OUT && (!today.hasCheckedIn || today.hasCheckedOut)) return Result.success()
        }

        val shift = inputData.getString("shift").orEmpty()
        val clock = Format.clock(inputData.getString("clock").orEmpty())
        if (kind == Reminder.CHECK_IN) {
            Notifier.showReminder(ctx, Reminder.CHECK_IN, ctx.getString(R.string.remind_in_title), ctx.getString(R.string.remind_in_body, shift, clock))
        } else {
            Notifier.showReminder(ctx, Reminder.CHECK_OUT, ctx.getString(R.string.remind_out_title), ctx.getString(R.string.remind_out_body, shift, clock))
        }
        Reminder.markShown(ctx, kind, date)
        return Result.success()
    }
}
