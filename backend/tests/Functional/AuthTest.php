<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;

class AuthTest extends ApiTestCase
{
    public function testUnknownAndInactiveEmailsGetTheSameAnswerAndNoMail(): void
    {
        $this->user('gone@example.com', 'Gone', active: false);

        $unknown = $this->api('POST', '/api/auth/request-otp', ['email' => 'nobody@example.com']);
        self::assertResponseIsSuccessful();
        self::assertEmailCount(0);

        $inactive = $this->api('POST', '/api/auth/request-otp', ['email' => 'gone@example.com']);
        self::assertResponseIsSuccessful();
        self::assertEmailCount(0);

        self::assertSame($unknown, $inactive);
    }

    public function testLoginWithEmailedCode(): void
    {
        $this->user('alice@example.com', 'Alice');

        $this->api('POST', '/api/auth/request-otp', ['email' => ' Alice@Example.com ']);
        self::assertEmailCount(1);
        $code = $this->lastOtpCode('alice@example.com');

        $wrong = str_pad((string) (((int) $code + 1) % 1000000), 6, '0', \STR_PAD_LEFT);
        $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $wrong]);
        self::assertResponseStatusCodeSame(401);

        $data = $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $code]);
        self::assertResponseIsSuccessful();
        self::assertSame('alice@example.com', $data['user']['email']);
        self::assertFalse($data['user']['isAdmin']);

        $me = $this->api('GET', '/api/auth/me');
        self::assertSame('Alice', $me['user']['name']);

        // A code works only once.
        $this->client->getCookieJar()->clear();
        $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $code]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testExpiredCodeIsRejected(): void
    {
        $this->user('alice@example.com', 'Alice');
        $this->api('POST', '/api/auth/request-otp', ['email' => 'alice@example.com']);
        $code = $this->lastOtpCode('alice@example.com');

        self::mockTime('2026-12-03 10:11:00');
        $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $code]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testCodeLocksAfterFiveWrongGuesses(): void
    {
        $this->user('alice@example.com', 'Alice');
        $this->api('POST', '/api/auth/request-otp', ['email' => 'alice@example.com']);
        $code = $this->lastOtpCode('alice@example.com');
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; ++$i) {
            $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $wrong]);
            self::assertResponseStatusCodeSame(401);
        }
        $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $code]);
        self::assertResponseStatusCodeSame(401);
    }

    public function testRequestingANewCodeInvalidatesTheOldOne(): void
    {
        $this->user('alice@example.com', 'Alice');
        $this->api('POST', '/api/auth/request-otp', ['email' => 'alice@example.com']);
        $first = $this->lastOtpCode('alice@example.com');
        $this->api('POST', '/api/auth/request-otp', ['email' => 'alice@example.com']);
        $second = $this->lastOtpCode('alice@example.com');

        if ($first !== $second) {
            $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $first]);
            self::assertResponseStatusCodeSame(401);
        }
        $this->api('POST', '/api/auth/verify-otp', ['email' => 'alice@example.com', 'code' => $second]);
        self::assertResponseIsSuccessful();
    }

    public function testAdminFromEnvIsCreatedOnFirstLogin(): void
    {
        $this->loginAs('admin@example.com');
        $me = $this->api('GET', '/api/auth/me');
        self::assertTrue($me['user']['isAdmin']);

        $this->api('GET', '/api/admin/users');
        self::assertResponseIsSuccessful();
    }

    public function testAccessRules(): void
    {
        $this->user('alice@example.com', 'Alice');

        $this->api('GET', '/api/requests/mine');
        self::assertResponseStatusCodeSame(401);

        $this->loginAs('alice@example.com');
        $data = $this->api('GET', '/api/admin/users');
        self::assertResponseStatusCodeSame(403);
        self::assertArrayHasKey('error', $data);

        // State-changing API calls need the X-Requested-With header (CSRF protection).
        $this->client->request('POST', '/api/requests', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(403);

        $this->api('POST', '/api/auth/logout');
        self::assertResponseIsSuccessful();
        $this->api('GET', '/api/requests/mine');
        self::assertResponseStatusCodeSame(401);
    }

    public function testDeactivatedUserIsLoggedOut(): void
    {
        $alice = $this->user('alice@example.com', 'Alice');
        $id = $alice->getId();
        $this->loginAs('alice@example.com');
        $this->api('GET', '/api/requests/mine');
        self::assertResponseIsSuccessful();

        $this->em->getConnection()->executeStatement('UPDATE app_user SET is_active = 0 WHERE id = ?', [$id]);
        $this->api('GET', '/api/requests/mine');
        self::assertResponseStatusCodeSame(401);
    }
}
