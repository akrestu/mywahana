<?php

namespace App\Notifications;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

/**
 * Notifikasi alur approval PIC area untuk keempat jenis inspeksi.
 */
class InspeksiApprovalPic extends Notification
{
    /**
     * @param  string  $type  'menunggu' (ke PIC) | 'revisi' | 'ditolak' | 'disetujui' (ke pembuat)
     */
    public function __construct(
        private readonly Model $record,
        private readonly string $slug,
        private readonly string $type,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', WebPushChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        $label = 'Inspeksi '.ucfirst($this->slug);
        $base = "/sap/inspeksi-{$this->slug}/{$this->record->id}";
        $tanggal = $this->record->tanggal->format('d/m/Y');
        $pic = $this->record->pic?->name ?? 'PIC area';

        return match ($this->type) {
            'menunggu' => [
                'message' => "Form {$label} dari {$this->record->user->name} pada {$tanggal} menunggu approval Anda sebagai PIC area.",
                'url' => "{$base}/approval",
            ],
            'revisi' => [
                'message' => "Form {$label} tanggal {$tanggal} diminta revisi oleh {$pic}: {$this->record->revisi_catatan}",
                'url' => "{$base}/edit",
            ],
            'ditolak' => [
                'message' => "Form {$label} tanggal {$tanggal} ditolak oleh {$pic}.",
                'url' => $base,
            ],
            default => [
                'message' => "Form {$label} tanggal {$tanggal} telah disetujui oleh {$pic}.",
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
