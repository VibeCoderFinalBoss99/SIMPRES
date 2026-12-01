<?php

namespace App\Notifications;

use App\Models\WorkLocation;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email berisi kode 6 angka untuk lupa kata sandi (kode diketik di aplikasi, bukan tautan). */
class PasswordOtp extends Notification
{
    public function __construct(public string $code, public int $minutes) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Kode lupa kata sandi SIMPRES: '.$this->code)
            ->view(['html' => 'emails.password-otp', 'text' => 'emails.password-otp-text'], [
                'user' => $notifiable,
                'code' => $this->code,
                'minutes' => $this->minutes,
                'expiresAt' => now()->addMinutes($this->minutes)->format('H.i').' WITA',
                'office' => WorkLocation::first()?->name ?? 'UPTD Puskesmas Simbang',
            ]);
    }
}
