<?php

namespace App\Tests\EventListener;

use App\Entity\User;
use App\EventListener\UserQuotaListener;
use App\Service\EmailService;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;

final class UserQuotaListenerTest extends TestCase
{
    public function testAdminUpdateDoesNotSendQuotaNotification(): void
    {
        $emailService = $this->createMock(EmailService::class);
        $emailService->expects(self::never())->method('sendQuotaChangeEmail');

        $event = $this->createMock(PreUpdateEventArgs::class);
        $event->method('getObject')->willReturn((new User())->setType('Administration'));
        $event->expects(self::never())->method('hasChangedField');

        $listener = new UserQuotaListener($emailService, $this->createMock(RouterInterface::class));
        $listener->preUpdate($event);
    }

    public function testResellerUpdateWithoutQuotaChangeDoesNotSendNotification(): void
    {
        $emailService = $this->createMock(EmailService::class);
        $emailService->expects(self::never())->method('sendQuotaChangeEmail');

        $event = $this->createMock(PreUpdateEventArgs::class);
        $event->method('getObject')->willReturn((new User())->setType('Revendeur'));
        $event->expects(self::once())->method('hasChangedField')->with('quotas')->willReturn(false);

        $listener = new UserQuotaListener($emailService, $this->createMock(RouterInterface::class));
        $listener->preUpdate($event);
    }
}
