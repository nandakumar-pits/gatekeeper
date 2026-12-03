<?php

namespace App\Security;

use App\Entity\User;
use App\Http\Presenter;
use App\Repository\UserRepository;
use App\Service\AdminEmails;
use App\Service\OtpService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/** POST /api/auth/verify-otp {email, code}: logs the user in with the emailed code. */
class OtpAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly UserRepository $users,
        private readonly AdminEmails $adminEmails,
        private readonly UserProvider $userProvider,
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly Presenter $presenter,
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return $request->isMethod('POST') && $request->getPathInfo() === '/api/auth/verify-otp';
    }

    public function authenticate(Request $request): Passport
    {
        $data = json_decode($request->getContent(), true);
        $email = User::normalizeEmail(\is_array($data) && \is_string($data['email'] ?? null) ? $data['email'] : '');
        $code = \is_array($data) && \is_scalar($data['code'] ?? null) ? (string) $data['code'] : '';

        if ($email === '' || $code === '' || !$this->otp->verify($email, $code)) {
            throw new CustomUserMessageAuthenticationException('The code is wrong or has expired. Request a new code.');
        }

        return new SelfValidatingPassport(new UserBadge($email, function (string $email): User {
            // Admins from ADMIN_EMAILS get a user record the first time they log in.
            if ($this->users->findOneByEmail($email) === null && $this->adminEmails->isAdmin($email)) {
                $this->em->persist(new User($email, ucfirst(strstr($email, '@', true) ?: $email), $this->clock->now()));
                $this->em->flush();
            }

            return $this->userProvider->loadUserByIdentifier($email);
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        /** @var User $user */
        $user = $token->getUser();

        return new JsonResponse(['user' => $this->presenter->me($user)]);
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => strtr($exception->getMessageKey(), $exception->getMessageData())], Response::HTTP_UNAUTHORIZED);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['error' => 'Please log in.'], Response::HTTP_UNAUTHORIZED);
    }
}
