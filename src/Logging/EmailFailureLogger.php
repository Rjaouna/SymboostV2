<?php

namespace App\Logging;

use App\Entity\User;
use Psr\Log\LoggerInterface;

final class EmailFailureLogger
{
    private array $secrets = [];

    public function __construct(private readonly LoggerInterface $logger, #[\SensitiveParameter] string $mailerDsn = '')
    {
        if ($mailerDsn !== '') {
            $this->secrets[] = $mailerDsn;
            $password = parse_url($mailerDsn, PHP_URL_PASS);
            if (is_string($password) && $password !== '') {
                $password = rawurldecode($password);
                $this->secrets = array_merge($this->secrets, [$password, rawurlencode($password), base64_encode($password)]);
            }
        }
    }

    public function logFailure(string $operation, User $user, string $template, \Throwable $exception, string $stage = 'send'): void
    {
        $recipient = $user->getEmail();
        $this->logger->error('Email notification failed.', [
            'operation' => $operation,
            'user_id' => $user->getId(),
            'recipient' => $recipient === null ? null : $this->redact($recipient),
            'template' => $template,
            'stage' => $stage,
            'exception' => $this->exceptionDetails($exception),
        ]);
    }

    private function exceptionDetails(\Throwable $exception, int $depth = 0): array
    {
        // Never normalize the email, user object, trace arguments or SMTP debug (AUTH).
        $details = [
            'class' => $exception::class,
            'message' => $this->redact($exception->getMessage()),
            'code' => $exception->getCode(),
            'file' => $exception->getFile().':'.$exception->getLine(),
            'trace' => array_map(static fn (array $frame): string => ($frame['file'] ?? '[internal]').':'.($frame['line'] ?? 0), array_slice($exception->getTrace(), 0, 20)),
        ];

        if ($exception->getPrevious() !== null) {
            $details['previous'] = $depth < 5
                ? $this->exceptionDetails($exception->getPrevious(), $depth + 1)
                : ['message' => '[Exception chain truncated]'];
        }

        return $details;
    }

    private function redact(string $value): string
    {
        $value = str_replace($this->secrets, '[REDACTED]', $value);

        return preg_replace_callback('~\b[a-z][a-z0-9+.-]*://[^\s\'"<>]+~i', static function (array $match): string {
            $url = $match[0];
            $at = strrpos($url, '@');
            if ($at === false) {
                return $url;
            }

            return substr($url, 0, strpos($url, '://') + 3).'[REDACTED]@'.substr($url, $at + 1);
        }, $value) ?? '[Unreadable exception message]';
    }
}
