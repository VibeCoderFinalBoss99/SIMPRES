<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Hari libur nasional dan cuti bersama Indonesia dari kalender publik Google (format iCalendar).
 * Hanya acara berketerangan "Hari libur nasional" yang diambil; hari perayaan (bukan tanggal merah) dilewati.
 */
class HolidayFeed
{
    public const URL = 'https://calendar.google.com/calendar/ical/id.indonesian%23holiday%40group.v.calendar.google.com/public/basic.ics';

    /**
     * @param  int[]  $years
     * @return array<string, string> ['2026-12-25' => 'Hari Raya Natal'], urut tanggal
     */
    public static function fetch(array $years): array
    {
        $response = Http::timeout(15)->get(self::URL);
        if (! $response->successful()) {
            throw new \RuntimeException('Kalender libur tidak bisa diambil (HTTP '.$response->status().').');
        }

        return self::parse($response->body(), $years);
    }

    /** @return array<string, string> */
    public static function parse(string $ics, array $years): array
    {
        // Baris panjang di iCalendar dilanjutkan di baris berikutnya yang diawali spasi.
        $ics = preg_replace('/\r?\n[ \t]/', '', $ics);
        preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $events);

        $list = [];
        foreach ($events[1] as $event) {
            if (! preg_match('/^DTSTART;VALUE=DATE:(\d{4})(\d{2})(\d{2})/m', $event, $d)
                || ! preg_match('/^SUMMARY:(.*)$/m', $event, $s)
                || ! preg_match('/^DESCRIPTION:Hari libur nasional/m', $event)
                || ! in_array((int) $d[1], $years, true)) {
                continue;
            }
            $date = "{$d[1]}-{$d[2]}-{$d[3]}";
            $name = trim(str_replace(['\\,', '\\;'], [',', ';'], $s[1]));
            $list[$date] = isset($list[$date]) ? $list[$date].' / '.$name : $name;
        }
        ksort($list);

        return $list;
    }
}
