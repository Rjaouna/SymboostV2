<?php

namespace App\Email;

use App\Entity\EmailDeliveryLog;
use App\Entity\EmailTemplate;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

final class ManagedMailer
{
    public function __construct(private MailerInterface $mailer, private Connection $db, private EmailContent $content, private LoggerInterface $logger) {}

    public function send(string $key, Email $email, array $values = [], bool $test = false): void
    {
        EmailCatalog::get($key);
        $version = 0;
        $fallback = false;
        $logSubject = EmailCatalog::get($key)[0];
        try {
            if ($test) throw new \LogicException('Test de modèle');
            $row = $this->db->fetchAssociative('SELECT published, version FROM email_template WHERE `key` = ?', [$key]);
            if ($row && $row['published'] !== null) {
                $published = json_decode($row['published'], true, 512, JSON_THROW_ON_ERROR);
                $rendered = $this->content->render($key, $published, $values);
                if ($email instanceof TemplatedEmail) $email->markAsRendered();
                $html = $this->wrap($rendered['html'], $rendered['preview'], $rendered['logo'], $rendered['footer']);
                $email->subject($rendered['subject'])->html($html)->text(html_entity_decode(strip_tags(str_replace(['</p>', '<br>', '<br/>'], "\n", $rendered['html'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $version = (int) $row['version'];
                $logSubject = $published['subject'];
            } else $fallback = true;
        } catch (\Throwable $error) {
            if ($test) {
                $fallback = false;
            } else {
            $fallback = true;
            $this->logger->warning('Email template fallback.', ['template' => $key, 'exception_class' => $error::class]);
            }
        }
        $headers = $email->getHeaders();
        $headers->addTextHeader('X-SymBoost-Template', $key);
        $headers->addTextHeader('X-SymBoost-Version', (string) $version);
        $headers->addTextHeader('X-SymBoost-Fallback', $fallback ? '1' : '0');
        // The logged subject never contains substituted security tokens.
        $headers->addTextHeader('X-SymBoost-Log-Subject', base64_encode($logSubject));
        try {
            $this->mailer->send($email);
        } catch (\Throwable $error) {
            $this->record($email, 'failed', $error::class);
            throw $error;
        }
    }

    public function wrap(string $body, string $preview = '', string $logo = '', string $footer = 'L’équipe SymBoost'): string
    {
        return '<!doctype html><html lang="fr"><head><meta charset="UTF-8"></head><body style="margin:0;background:#f4f5f7;font-family:Arial,sans-serif;color:#18181a;">'
            .'<div style="display:none;max-height:0;overflow:hidden;">'.htmlspecialchars(html_entity_decode($preview, ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_QUOTES, 'UTF-8').'</div>'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0"><tr><td align="center" style="padding:24px 12px;">'
            .'<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:620px;background-color:#ffffff;border:1px solid #dfe1e5;">'
            .'<tr><td style="padding:24px 28px;border-bottom:1px solid #dfe1e5;color:#c81032;font-size:22px;font-weight:bold;">'
            .($logo !== '' ? '<img alt="SYM BOOST" width="140" src="'.htmlspecialchars($logo, ENT_QUOTES, 'UTF-8').'">' : 'SYM BOOST').'</td></tr>'
            .'<tr><td style="padding:24px 28px;line-height:1.6;">'.$body.'</td></tr>'
            .'<tr><td style="padding:16px 28px;border-top:1px solid #dfe1e5;color:#686b72;font-size:13px;">'.htmlspecialchars($footer, ENT_QUOTES, 'UTF-8').'</td></tr>'
            .'</table></td></tr></table></body></html>';
    }

    public function record(Email $email, string $status, ?string $error = null): void
    {
        $headers = $email->getHeaders();
        if (!$headers->has('X-SymBoost-Template')) return;
        try {
            $this->db->insert('email_delivery_log', [
                'template_key' => $headers->get('X-SymBoost-Template')->getBodyAsString(),
                'recipient' => $email->getTo()[0]?->getAddress() ?? '',
                'subject' => base64_decode($headers->get('X-SymBoost-Log-Subject')->getBodyAsString(), true) ?: '',
                'version' => (int) $headers->get('X-SymBoost-Version')->getBodyAsString(),
                'status' => $status, 'error' => $error ? substr($error, 0, 255) : null,
                'fallback' => $headers->get('X-SymBoost-Fallback')->getBodyAsString() === '1',
                'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $exception) {
            $this->logger->error('Email delivery log unavailable.', ['exception_class' => $exception::class]);
        }
    }
}
