<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    // start_time dan end_time (TIME) dibiarkan string, contoh "07:30:00".
    protected $fillable = [
        'name',
        'start_time',
        'end_time',
        'late_tolerance_min',
    ];

    protected $casts = [
        'late_tolerance_min' => 'integer',
    ];

    /** Shift Pagi: jam kerja tetap semua pegawai non-shift. Jika belum ada, shift yang paling pagi. */
    public static function morningId(): ?int
    {
        return self::where('name', 'Pagi')->value('id') ?? self::orderBy('start_time')->value('id');
    }

    /** Lama shift dalam menit; shift yang melewati tengah malam (21.00-07.00) dihitung sampai esok hari. */
    public function minutes(): int
    {
        $from = \Illuminate\Support\Carbon::parse($this->start_time);
        $to = \Illuminate\Support\Carbon::parse($this->end_time);
        if ($to->lte($from)) {
            $to->addDay();
        }

        return (int) $from->diffInMinutes($to);
    }

    /** Urutan tampil: Pagi, Siang, Malam, Tengah Malam, lalu shift lain menurut jam masuk. */
    public static function ordered(): \Illuminate\Database\Eloquent\Collection
    {
        return self::query()->withCount('schedules')->orderByRaw("FIELD(name, 'Pagi', 'Siang', 'Malam', 'Tengah Malam') = 0")
            ->orderByRaw("FIELD(name, 'Pagi', 'Siang', 'Malam', 'Tengah Malam')")
            ->orderBy('start_time')->get();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }
}
