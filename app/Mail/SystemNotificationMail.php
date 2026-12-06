<?php

namespace App\Mail;

use App\Models\SystemNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SystemNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 10;

    public SystemNotification $notification;

    public function __construct(SystemNotification $notification)
    {
        $this->notification = $notification;
    }

    public function build()
    {
        return $this->subject('[StockMate] ' . $this->notification->title)
            ->view('emails.system-notification', [
                'notification' => $this->notification,
            ]);
    }
}
