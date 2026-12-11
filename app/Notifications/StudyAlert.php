<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class StudyAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(public string $title, public string $message, public string $target, public int $noticeId)
    {
        //
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->line('The introduction to the notification.')
            ->action('Notification Action', url('/'))
            ->line('Thank you for using our application!');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toWebPush(object $notifiable, Notification $notification): WebPushMessage
    {
        $target = in_array($this->target, ['dashboard', 'tasks', 'schedule'], true) ? $this->target : 'dashboard';

        return (new WebPushMessage)
            ->title($this->title)->body($this->message)->dir('rtl')->lang('ar')
            ->tag('study-'.$this->noticeId)->data(['url' => route('dashboard').'#'.$target])
            ->options(['TTL' => 3600]);
    }

    public function toArray(object $notifiable): array
    {
        return [
            //
        ];
    }
}
