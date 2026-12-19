<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PresensiManualAdded extends Notification
{
    use Queueable;

    public function __construct(
        public ?string $tglPresensi = null,
        public ?string $jamIn = null,
        public ?string $jamOut = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $pesan = 'Data absensi tanggal ' . $this->tglPresensi . ' ditambahkan oleh HR (Input Manual)';
        $pesan .= $this->jamIn ? ' — masuk ' . substr((string) $this->jamIn, 0, 5) : '';
        $pesan .= $this->jamOut ? ', pulang ' . substr((string) $this->jamOut, 0, 5) : '';
        $pesan .= '.';

        return [
            'type' => 'presensi_manual_added',
            'message' => $pesan,
        ];
    }

    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
