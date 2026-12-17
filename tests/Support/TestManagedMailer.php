<?php

namespace App\Tests\Support;

use App\Email\{EmailContent, ManagedMailer};
use Doctrine\DBAL\DriverManager;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;

final class TestManagedMailer
{
    public static function wrap(MailerInterface $transport): ManagedMailer
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE email_template (`key` TEXT, published TEXT, version INTEGER)');
        return new ManagedMailer($transport, $db, new EmailContent(), new NullLogger());
    }
}
