<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractLoginFormAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\CsrfTokenBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;
use Symfony\Component\Security\Http\Util\TargetPathTrait;

class LoginAuthenticator extends AbstractLoginFormAuthenticator
{
    use TargetPathTrait;

    public const LOGIN_ROUTE = 'app_login';

    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
        private EntityManagerInterface $entityManager,
    ) {}

    public function authenticate(Request $request): Passport
    {
        $email = $request->getPayload()->getString('email');

        $request->getSession()->set(SecurityRequestAttributes::LAST_USERNAME, $email);

        return new Passport(
            new UserBadge($email),
            new PasswordCredentials($request->getPayload()->getString('password')),
            [
                new CsrfTokenBadge('authenticate', $request->getPayload()->getString('_csrf_token')),
                new RememberMeBadge(),
            ]
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        $user = $token->getUser();

        if ($user instanceof User) {
            $user->setLastActiveAt(new \DateTimeImmutable());
            $this->entityManager->flush();

            if ($user->mustChangePassword()) {
                return new RedirectResponse($this->urlGenerator->generate('app_profile'));
            }
        }

        if ($targetPath = $this->getTargetPath($request->getSession(), $firewallName)) {
            if ($this->isInteractiveTargetPath($targetPath)) {
                return new RedirectResponse($targetPath);
            }

            $this->removeTargetPath($request->getSession(), $firewallName);
        }

        // The default landing page is used whenever the saved destination is technical.
        return new RedirectResponse($this->urlGenerator->generate('app_syma_business'));
    }

    private function isInteractiveTargetPath(string $targetPath): bool
    {
        $parts = parse_url($targetPath);

        if (!is_array($parts) || isset($parts['scheme']) || isset($parts['host'])) {
            return false;
        }

        $path = $parts['path'] ?? null;

        if (!is_string($path) || !str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return false;
        }

        return !str_starts_with($path, '/api/') && $path !== '/api';
    }

    protected function getLoginUrl(Request $request): string
    {
        return $this->urlGenerator->generate(self::LOGIN_ROUTE);
    }
}
