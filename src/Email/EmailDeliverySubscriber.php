<?php

namespace App\Email;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Event\{MessageEvent, SentMessageEvent, FailedMessageEvent};
use Symfony\Component\Mime\Email;

final class EmailDeliverySubscriber implements EventSubscriberInterface
{
    public function __construct(private ManagedMailer $mailer) {}
    public static function getSubscribedEvents(): array
    {
        return [MessageEvent::class => 'queued', SentMessageEvent::class => 'sent', FailedMessageEvent::class => 'failed'];
    }
    public function queued(MessageEvent $event): void
    {
        if ($event->isQueued() && $event->getMessage() instanceof Email) $this->mailer->record($event->getMessage(), 'queued');
    }
    public function sent(SentMessageEvent $event): void
    {
        $message = $event->getMessage()->getOriginalMessage();
        if ($message instanceof Email) $this->mailer->record($message, 'accepted');
    }
    public function failed(FailedMessageEvent $event): void
    {
        if ($event->getMessage() instanceof Email) $this->mailer->record($event->getMessage(), 'failed', $event->getError()::class);
    }
}
