<?php

namespace App\Notifications;

use App\Models\ObservasiKeselamatan;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notifikasi approval atasan pekerja pada Observasi Keselamatan.
 */
class ObservasiKeselamatanApprovalAtasan extends Notification
{
    /**
     * @param  string  $type  'menunggu' (ke atasan) | 'disetujui' | 'ditolak' (ke pembuat)
     */
    public function __construct(
        private readonly ObservasiKeselamatan $record,
        private readonly string $type,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        $base = "/sap/observasi-keselamatan/{$this->record->id}";
        $tanggal = $this->record->tanggal->format('d/m/Y');
        $pekerja = $this->record->pekerja?->name ?? 'pekerja';
        $atasan = $this->record->atasan?->name ?? 'atasan';

        return match ($this->type) {
            'menunggu' => [
                'message' => "Observasi Keselamatan terhadap {$pekerja} oleh {$this->record->user->name} pada {$tanggal} menunggu approval Anda sebagai atasan.",
                'url' => "{$base}/approval-atasan",
            ],
            'ditolak' => [
                'message' => "Observasi Keselamatan terhadap {$pekerja} tanggal {$tanggal} ditolak oleh {$atasan}.",
                'url' => $base,
            ],
            default => [
                'message' => "Observasi Keselamatan terhadap {$pekerja} tanggal {$tanggal} telah disetujui oleh {$atasan}.",
                'url' => $base,
            ],
        };
    }

    public function toWebPush(object $notifiable, object $notification): WebPushMessage
    {
        $data = $this->toDatabase($notifiable);

        return (new WebPushMessage)
            ->title('MyWahana HSE')
            ->icon('/logo.png')
            ->body($data['message'])
            ->action('Buka', 'open')
            ->data(['url' => $data['url']])
            ->options(['TTL' => 86400]);
    }
}
