<?php

namespace App\Tests\Service;

use App\Entity\User;
use App\Logging\EmailFailureLogger;
use App\Repository\UserRepository;
use App\Service\MonthlyUsageResetService;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class MonthlyUsageResetServiceTest extends TestCase
{
    public function testUsagesAreSavedBeforeNotificationsAndSuccessfulSendsAreCounted(): void
    {
        $users = $this->users(2);
        $flushed = false;
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('flush')->willReturnCallback(function () use ($users, &$flushed): void {
            $this->assertUsagesReset($users);
            $flushed = true;
        });
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(2))->method('send')->willReturnCallback(function (Email $email) use (&$flushed): void {
            self::assertTrue($flushed);
            self::assertSame('service@sym-boost.com', $email->getFrom()[0]->getAddress());
        });
        $handler = new TestHandler();

        $result = $this->service($manager, $mailer, $users, $handler)->reset();

        self::assertSame(2, $result->usersReset);
        self::assertSame(2, $result->notificationsSent);
        self::assertSame(0, $result->notificationsFailed);
        self::assertSame([], $handler->getRecords());
    }

    public function testInvalidRecipientsAndSmtpErrorsAreLoggedWithoutStoppingOtherNotifications(): void
    {
        $users = $this->users(3);
        $users[1]->setEmail('invalid-email');
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('flush');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(2))->method('send')->willReturnCallback(static function (Email $email): void {
            if ($email->getTo()[0]->getAddress() === 'reseller1@example.test') {
                throw new TransportException('535 5.7.8 SMTP authentication failed');
            }
        });
        $handler = new TestHandler();

        $result = $this->service($manager, $mailer, $users, $handler)->reset();

        $this->assertUsagesReset($users);
        self::assertSame(3, $result->usersReset);
        self::assertSame(1, $result->notificationsSent);
        self::assertSame(2, $result->notificationsFailed);
        $records = $handler->getRecords();
        self::assertCount(2, $records);
        self::assertSame('monthly_usage_reset', $records[0]->context['operation']);
        self::assertSame(1, $records[0]->context['user_id']);
        self::assertSame('reseller1@example.test', $records[0]->context['recipient']);
        self::assertSame('send', $records[0]->context['stage']);
        self::assertSame(TransportException::class, $records[0]->context['exception']['class']);
        self::assertStringContainsString('535', $records[0]->context['exception']['message']);
        self::assertSame('preparation', $records[1]->context['stage']);
        self::assertSame('invalid-email', $records[1]->context['recipient']);
        self::assertSame('emails/usages/usage_reset.html.twig', $records[1]->context['template']);
    }

    public function testEightFailuresKeepEightCausesAndTheResetResult(): void
    {
        $users = $this->users(8);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('flush');
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::exactly(8))->method('send')->willThrowException(new TransportException('SMTP connection timed out'));
        $handler = new TestHandler();

        $result = $this->service($manager, $mailer, $users, $handler)->reset();

        self::assertSame(8, $result->usersReset);
        self::assertSame(0, $result->notificationsSent);
        self::assertSame(8, $result->notificationsFailed);
        self::assertCount(8, $handler->getRecords());
        self::assertCount(8, array_unique(array_map(static fn ($record) => $record->context['recipient'], $handler->getRecords())));
        $this->assertUsagesReset($users);
    }

    public function testAResetDatabaseFailureDoesNotSendNotifications(): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $failure = new \RuntimeException('Database flush failed');
        $manager->method('flush')->willThrowException($failure);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $handler = new TestHandler();

        $this->expectExceptionObject($failure);
        $this->service($manager, $mailer, $this->users(1), $handler)->reset();
    }

    public function testMonthlyResetDoesNotEraseChapeletsAlreadyBoughtWithBonus(): void
    {
        $users = $this->users(1);
        $usage = $users[0]->getSimUsages()->first();
        $usage->setUsed(-3);
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->expects(self::once())->method('flush');
        $this->service($manager, $this->createMock(MailerInterface::class), $users, new TestHandler())->reset();
        self::assertSame(-3, $usage->getUsed());
        self::assertSame(1200, $usage->getBonusTtcCents());
    }

    private function service(EntityManagerInterface $manager, MailerInterface $mailer, array $users, TestHandler $handler): MonthlyUsageResetService
    {
        $repository = $this->createMock(UserRepository::class);
        $repository->method('findAll')->willReturn($users);

        $urls = $this->createMock(\Symfony\Component\Routing\Generator\UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('https://symboost.test/');
        return new MonthlyUsageResetService($manager, $repository, \App\Tests\Support\TestManagedMailer::wrap($mailer), \App\Tests\Support\TestEmailFailureLogger::create(new Logger('email', [$handler])), $urls);
    }

    private function users(int $count): array
    {
        $users = [];
        for ($id = 1; $id <= $count; ++$id) {
            $user = (new User())->setEmail('reseller'.$id.'@example.test')
                ->setSim5Usage(5)->setSim10Usage(10)->setSim15Usage(15)->setSim20Usage(20);
            (new \ReflectionProperty(User::class, 'id'))->setValue($user, $id);
            $usage = $user->usageFor((new \App\Entity\SimType())->setNom('Nouveau type '.$id), true);
            $usage->redeem(1, 1200);
            $usage->setUsed(17);
            $users[] = $user;
        }

        return $users;
    }

    private function assertUsagesReset(array $users): void
    {
        foreach ($users as $user) {
            self::assertSame(0, $user->getSim5Usage());
            self::assertSame(0, $user->getSim10Usage());
            self::assertSame(0, $user->getSim15Usage());
            self::assertSame(0, $user->getSim20Usage());
            foreach ($user->getSimUsages() as $usage) {
                self::assertSame(0, $usage->getUsed());
                self::assertSame(1, $usage->getBonusChapelets());
                self::assertSame(1200, $usage->getBonusTtcCents());
            }
        }
    }
}
