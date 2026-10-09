<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;

final class RegistrationHumanChallenge
{
    private const SESSION_KEY = 'registration_human_challenge';
    private const LIFETIME_SECONDS = 600;

    /** @return array{question: string} */
    public function issue(Request $request): array
    {
        $left = random_int(5, 18);
        $right = random_int(2, $left);
        $subtract = random_int(0, 1) === 1;
        $answer = $subtract ? $left - $right : $left + $right;
        $operator = $subtract ? '−' : '+';
        $nonce = bin2hex(random_bytes(16));

        $request->getSession()->set(self::SESSION_KEY, [
            'answer_hash' => hash('sha256', $answer.'|'.$nonce),
            'nonce' => $nonce,
            'expires_at' => time() + self::LIFETIME_SECONDS,
        ]);

        return ['question' => sprintf('Vérification humaine : combien font %d %s %d ?', $left, $operator, $right)];
    }

    public function validate(Request $request, mixed $answer): bool
    {
        $challenge = $request->getSession()->get(self::SESSION_KEY);
        $request->getSession()->remove(self::SESSION_KEY);

        if (!is_array($challenge)
            || !isset($challenge['answer_hash'], $challenge['nonce'], $challenge['expires_at'])
            || !is_string($challenge['answer_hash'])
            || !is_string($challenge['nonce'])
            || !is_int($challenge['expires_at'])
            || $challenge['expires_at'] < time()
        ) {
            return false;
        }

        $submitted = trim((string) $answer);
        if (!preg_match('/^\d{1,2}$/', $submitted)) {
            return false;
        }

        return hash_equals($challenge['answer_hash'], hash('sha256', $submitted.'|'.$challenge['nonce']));
    }
}
