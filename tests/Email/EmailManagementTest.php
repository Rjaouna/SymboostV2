<?php

namespace App\Tests\Email;

use App\Email\{EmailCatalog, EmailContent, ManagedMailer};
use App\Entity\EmailTemplate;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class EmailManagementTest extends TestCase
{
    public function testAllOriginalsRenderWithExamplesAndSafeLinks(): void
    {
        $content = new EmailContent();
        foreach (array_keys(EmailCatalog::all()) as $key) {
            $rendered = $content->render($key, $content->original($key), $content->examples($key));
            self::assertStringNotContainsString('{{', $rendered['html'], $key);
            self::assertNotEmpty($rendered['html'], $key);
        }
        self::assertStringContainsString('href="https://example.com/demo"', $content->render('account.reset', $content->original('account.reset'), $content->examples('account.reset'))['html']);
    }

    public function testRejectsUnknownVariablesMissingSecurityLinksAndHeaderInjection(): void
    {
        $content = new EmailContent();
        foreach ([
            ['subject' => 'Sujet', 'html' => '<p>{{ secret }}</p>'],
            ['subject' => "Sujet\r\nBcc: other@example.com", 'html' => '<p>{{ lien }}</p>'],
            ['subject' => 'Sujet', 'html' => '<p>Sans lien</p>'],
            ['subject' => 'Sujet', 'html' => '<p>{{ lien }}</p>{% include "x" %}'],
        ] as $invalid) {
            try { $content->validate('account.reset', $invalid); self::fail('Contenu accepté à tort.'); }
            catch (\InvalidArgumentException) { self::assertTrue(true); }
        }
    }

    public function testSanitizesHtmlAndEscapesValues(): void
    {
        $content = new EmailContent();
        $result = $content->render('bonus.granted', ['subject' => 'Bonus', 'html' => '<p onclick="evil()">{{ nom }} {{ montant }}</p><script>alert(1)</script><a href="javascript:evil()">x</a>'], ['nom' => '<img src=x>', 'montant' => '20']);
        self::assertStringNotContainsString('onclick', $result['html']);
        self::assertStringNotContainsString('<script', $result['html']);
        self::assertStringNotContainsString('javascript:', $result['html']);
        self::assertStringContainsString('&lt;img', $result['html']);
    }

    public function testDraftDoesNotAffectPublishedVersion(): void
    {
        $row = new EmailTemplate('bonus.granted', ['subject' => 'original']);
        $row->save(['subject' => 'published'], 'admin', true);
        $row->save(['subject' => 'draft'], 'admin', false);
        self::assertSame('published', $row->published['subject']);
        self::assertSame('draft', $row->draft['subject']);
        self::assertSame(1, $row->version);
        $row->restoreOriginal('admin');
        self::assertNull($row->published);
        self::assertSame(2, $row->version);
    }

    public function testOnlyPublishedContentIsSentAndRecipientsArePreserved(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE email_template (`key` TEXT, published TEXT, version INTEGER)');
        $content = new EmailContent();
        $published = ['subject' => 'Publié', 'preview' => '', 'html' => '<p>{{ montant }}</p>'];
        $db->insert('email_template', ['key' => 'bonus.granted', 'published' => json_encode($published), 'version' => 3]);
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::once())->method('send')->with(self::callback(static fn (Email $mail) =>
            $mail->getSubject() === 'Publié' && $mail->getTo()[0]->getAddress() === 'test@example.com' && str_contains($mail->getHtmlBody(), '42')
        ));
        (new ManagedMailer($transport, $db, $content, new NullLogger()))->send('bonus.granted',
            (new Email())->from('service@example.com')->to('test@example.com')->subject('Original')->text('Original'), ['montant' => '42']);
    }

    public function testInvalidPublishedContentFallsBackWithoutLosingAttachments(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE email_template (`key` TEXT, published TEXT, version INTEGER)');
        $db->insert('email_template', ['key' => 'account.reset', 'published' => '{"subject":"Invalide","html":"sans lien"}', 'version' => 1]);
        $transport = $this->createMock(MailerInterface::class);
        $transport->expects(self::once())->method('send')->with(self::callback(static fn (Email $mail) =>
            $mail->getSubject() === 'Original' && count($mail->getAttachments()) === 1
            && $mail->getHeaders()->get('X-SymBoost-Fallback')->getBodyAsString() === '1'
        ));
        (new ManagedMailer($transport, $db, new EmailContent(), new NullLogger()))->send('account.reset',
            (new Email())->from('service@example.com')->to('test@example.com')->subject('Original')->text('Original')->attach('file', 'test.txt'));
    }
}
