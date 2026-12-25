<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;

/**
 * An in-app message about one document. Mirrored by `PortalNotification` in resources/js/types/domain.ts.
 */
#[Queue('notifications')]
#[Tries(3)]
#[Backoff([15, 60, 180])]
#[Timeout(30)]
abstract class PortalNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * Stable name such as `invoice.issued`, stored so renaming a class cannot orphan rows.
     */
    abstract protected function event(): string;

    abstract protected function title(): string;

    abstract protected function body(): string;

    abstract protected function entity(): Model;

    /**
     * Relative, because queue workers do not know which host the user is on.
     */
    abstract protected function actionUrl(): string;

    protected function downloadUrl(): ?string
    {
        return null;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->event();
    }

    /**
     * @return array{event: string, title: string, body: string, entity_type: string, entity_id: mixed, action_url: string, download_url?: string}
     */
    public function toArray(object $notifiable): array
    {
        $downloadUrl = $this->downloadUrl();

        return [
            'event' => $this->event(),
            'title' => $this->title(),
            'body' => $this->body(),
            'entity_type' => $this->entity()->getMorphClass(),
            'entity_id' => $this->entity()->getKey(),
            'action_url' => $this->actionUrl(),
            ...($downloadUrl === null ? [] : ['download_url' => $downloadUrl]),
        ];
    }
}
