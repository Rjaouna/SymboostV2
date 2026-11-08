<?php

namespace App\Tests\Validator;

use App\Validator\NotCompromisedPassword;
use App\Validator\NotCompromisedPasswordValidator;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Constraints\NotCompromisedPasswordValidator as SymfonyPasswordValidator;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class NotCompromisedPasswordValidatorTest extends ConstraintValidatorTestCase
{
    private MockHttpClient $client;
    private AbstractLogger $logger;

    protected function createValidator(): ConstraintValidatorInterface
    {
        $this->client = new MockHttpClient(new MockResponse(''));
        $this->logger = new class extends AbstractLogger {
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };

        return new NotCompromisedPasswordValidator(new SymfonyPasswordValidator($this->client, 'UTF-8', true), $this->logger);
    }

    public function testAvailableServiceAllowsAPasswordNotInTheBreachList(): void
    {
        $this->validator->validate('Validator-test-only-8A!2026', new NotCompromisedPassword());

        $this->assertNoViolation();
        self::assertSame(1, $this->client->getRequestsCount());
        self::assertSame([], $this->logger->records);
    }

    public function testCompromisedPasswordsAreStillRejected(): void
    {
        $password = 'Validator-test-only-8A!2026';
        $this->client->setResponseFactory(new MockResponse(substr(strtoupper(sha1($password)), 5).":42\r\n"));
        $constraint = new NotCompromisedPassword();

        $this->validator->validate($password, $constraint);

        $this->buildViolation($constraint->message)
            ->setCode(NotCompromisedPassword::COMPROMISED_PASSWORD_ERROR)
            ->assertRaised();
    }

    public function testTransportFailureRejectsTheChangeAndDoesNotLogSecrets(): void
    {
        $password = 'Validator-test-only-8A!2026';
        $this->client->setResponseFactory(static function () use ($password): never {
            throw new TransportException('Simulated failure containing '.$password);
        });
        $constraint = new NotCompromisedPassword();

        $this->validator->validate($password, $constraint);

        $this->buildViolation($constraint->unavailableMessage)
            ->setCode(NotCompromisedPassword::CHECK_UNAVAILABLE_ERROR)
            ->assertRaised();
        self::assertCount(1, $this->logger->records);
        self::assertSame('error', $this->logger->records[0]['level']);
        $record = json_encode($this->logger->records, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($password, $record);
        self::assertStringNotContainsString(substr(strtoupper(sha1($password)), 0, 5), $record);
        self::assertArrayNotHasKey('exception', $this->logger->records[0]['context']);
    }

    public function testHttpServiceFailureIsAValidationErrorAndKeepsItsStatusForDiagnosis(): void
    {
        $this->client->setResponseFactory(new MockResponse('upstream failure', ['http_code' => 503]));
        $constraint = new NotCompromisedPassword();

        $this->validator->validate('Validator-test-only-8A!2026', $constraint);

        $this->buildViolation($constraint->unavailableMessage)
            ->setCode(NotCompromisedPassword::CHECK_UNAVAILABLE_ERROR)
            ->assertRaised();
        self::assertSame(503, $this->logger->records[0]['context']['http_status']);
    }
}
