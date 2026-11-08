<?php

namespace App\Validator;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Constraints\NotCompromisedPasswordValidator as SymfonyNotCompromisedPasswordValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;

final class NotCompromisedPasswordValidator extends ConstraintValidator
{
    public function __construct(
        #[Autowire(service: 'app.password_check_validator')]
        private readonly SymfonyNotCompromisedPasswordValidator $validator,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof NotCompromisedPassword) {
            throw new UnexpectedTypeException($constraint, NotCompromisedPassword::class);
        }

        $this->validator->initialize($this->context);

        try {
            $this->validator->validate($value, $constraint);
        } catch (HttpClientExceptionInterface $failure) {
            // Do not log the password, its hash prefix, HTTP response or trace.
            $this->logger->error('Password compromise check is unavailable.', [
                'failure_type' => $failure::class,
                'http_status' => $failure instanceof HttpExceptionInterface ? $failure->getResponse()->getStatusCode() : null,
            ]);

            // An unavailable check must reject the change, never silently accept it.
            $this->context->buildViolation($constraint->unavailableMessage)
                ->setCode(NotCompromisedPassword::CHECK_UNAVAILABLE_ERROR)
                ->addViolation();
        }
    }
}
