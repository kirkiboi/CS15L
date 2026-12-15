<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class MessageReceivedNotification extends Notification
{
    public function __construct(
        private readonly int $conversationId,
        private readonly string $senderName,
        private readonly string $listingTitle,
        private readonly string $messageBody,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        $preview = Str::limit($this->messageBody, 120);

        return [
            'type' => 'message',
            'title' => "New message from {$this->senderName}",
            'message' => "{$this->listingTitle}: {$preview}",
            'sender_name' => $this->senderName,
            'message_preview' => $preview,
            'listing_title' => $this->listingTitle,
            'conversation_id' => $this->conversationId,
            'url' => route('messages.show', $this->conversationId, false),
        ];
    }
}
