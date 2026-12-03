<?php

namespace App\Controller;

use App\Entity\User;
use App\Http\JsonBody;
use App\Http\Presenter;
use App\Service\OtpService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/auth')]
class AuthController extends ApiController
{
    #[Route('/request-otp', methods: ['POST'])]
    public function requestOtp(Request $request, OtpService $otp): JsonResponse
    {
        $email = JsonBody::from($request)->string('email', max: 180);
        $otp->issue($email, $request->getClientIp());

        // Same answer whether or not the email may log in.
        return $this->json(['message' => 'If this email has access, a login code is on its way.']);
    }

    /** Handled by App\Security\OtpAuthenticator; the route only has to exist. */
    #[Route('/verify-otp', methods: ['POST'])]
    public function verifyOtp(): never
    {
        throw new \LogicException('OtpAuthenticator handles this route.');
    }

    #[Route('/me', methods: ['GET'])]
    public function me(Presenter $presenter): JsonResponse
    {
        $user = $this->getUser();

        return $this->json(['user' => $user instanceof User ? $presenter->me($user) : null]);
    }
}
