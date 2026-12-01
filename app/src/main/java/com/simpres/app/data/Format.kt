package com.simpres.app.data

import java.time.LocalDate
import java.time.LocalDateTime
import java.time.LocalTime
import java.time.format.DateTimeFormatter
import java.util.Locale
import kotlin.math.roundToInt

/** Turns API values into the Indonesian text shown on screen. */
object Format {
    private val id = Locale("id", "ID")
    private val dateTime = DateTimeFormatter.ofPattern("yyyy-MM-dd HH:mm:ss")
    private val clock = DateTimeFormatter.ofPattern("HH.mm")
    private val dayDate = DateTimeFormatter.ofPattern("EEE, d MMM yyyy", id)
    private val longDate = DateTimeFormatter.ofPattern("EEEE, d MMMM yyyy", id)
    private val monthYear = DateTimeFormatter.ofPattern("MMMM yyyy", id)

    fun time(value: String?): String =
        value?.let { runCatching { LocalDateTime.parse(it, dateTime).format(clock) }.getOrNull() } ?: "--.--"

    /** "07:30:00" -> "07.30" */
    fun clock(value: String?): String =
        value?.let { runCatching { LocalTime.parse(it).format(clock) }.getOrNull() } ?: "--.--"

    fun day(value: String): String = runCatching { LocalDate.parse(value).format(dayDate) }.getOrDefault(value)
    fun longDay(value: LocalDate): String = value.format(longDate)
    fun monthTitle(value: LocalDate): String = value.format(monthYear).replaceFirstChar { it.uppercase() }
    fun month(value: LocalDate): String = value.toString().substring(0, 7)

    /** 390 -> "6 jam 30 menit", 45 -> "45 menit". */
    fun duration(minutes: Int): String {
        val h = minutes / 60
        val m = minutes % 60
        return listOfNotNull(if (h > 0) "$h jam" else null, if (m > 0 || h == 0) "$m menit" else null).joinToString(" ")
    }

    /** Jarak: di bawah 1 km dalam meter ("85 m"), di atasnya dalam km ("29,7 km") supaya mudah dibaca. */
    fun meters(value: Double?): String = value?.let {
        if (it >= 1000) "%.1f km".format(Locale("id"), it / 1000) else "${it.roundToInt()} m"
    } ?: "-"

    fun nowTime(): String = LocalTime.now().format(clock)

    fun attendanceStatus(status: String): String = when (status) {
        "hadir" -> "Tepat waktu"
        "terlambat" -> "Terlambat"
        "izin" -> "Izin"
        "alpa" -> "Tidak masuk kerja"
        else -> status
    }

    fun leaveType(type: String): String = when (type) {
        "izin_keluar" -> "Izin keluar jam kerja"
        "sakit" -> "Izin sakit"
        "cuti" -> "Cuti"
        else -> "Izin lainnya"
    }

    fun submissionStatus(status: String): String = when (status) {
        "menunggu" -> "Menunggu Konfirmasi"
        "diterima" -> "Diterima"
        "ditolak" -> "Ditolak"
        else -> status
    }

    fun initials(name: String): String =
        name.split(" ").filter { it.isNotBlank() }.take(2).joinToString("") { it.first().uppercase() }
}
