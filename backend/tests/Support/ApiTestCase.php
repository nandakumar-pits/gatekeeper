<?php

namespace App\Tests\Support;

use App\Entity\Application;
use App\Entity\Environment;
use App\Entity\Responsibility;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;

abstract class ApiTestCase extends WebTestCase
{
    use ClockSensitiveTrait;

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::mockTime('2026-12-03 10:00:00');
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $tool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);
    }

    protected function user(string $email, string $name, bool $active = true): User
    {
        $user = new User($email, $name);
        $user->setActive($active);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function environment(string $name): Environment
    {
        $env = new Environment($name);
        $this->em->persist($env);
        $this->em->flush();

        return $env;
    }

    protected function application(string $name): Application
    {
        $app = new Application($name);
        $this->em->persist($app);
        $this->em->flush();

        return $app;
    }

    protected function responsible(Environment $env, Application $app, User $user): Responsibility
    {
        $r = new Responsibility($env, $app, $user);
        $this->em->persist($r);
        $this->em->flush();

        return $r;
    }

    protected function loginAs(User|string $user): void
    {
        $email = $user instanceof User ? $user->getEmail() : $user;
        $this->client->getCookieJar()->clear();
        $this->api('POST', '/api/auth/request-otp', ['email' => $email]);
        self::assertResponseIsSuccessful();
        $code = $this->lastOtpCode($email);
        $this->api('POST', '/api/auth/verify-otp', ['email' => $email, 'code' => $code]);
        self::assertResponseIsSuccessful();
    }

    protected function lastOtpCode(string $email): string
    {
        $messages = array_values(array_filter(
            self::getMailerMessages(),
            static fn ($m) => $m instanceof Email && $m->getTo()[0]->getAddress() === $email && str_contains((string) $m->getSubject(), 'login code'),
        ));
        self::assertNotEmpty($messages, 'No OTP email sent to '.$email);
        preg_match('/(\d{6})$/', (string) end($messages)->getSubject(), $m);

        return $m[1];
    }

    /** @return array<string, mixed> */
    protected function api(string $method, string $uri, ?array $body = null): array
    {
        $this->client->request($method, $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
        ], content: $body !== null ? json_encode($body) : null);

        $content = $this->client->getResponse()->getContent();

        return json_decode($content ?: 'null', true) ?? [];
    }

    /** @return list<Email> */
    protected function mailsTo(string $email, ?string $subjectContains = null): array
    {
        return array_values(array_filter(
            self::getMailerMessages(),
            static fn ($m) => $m instanceof Email
                && \in_array($email, array_map(static fn ($a) => $a->getAddress(), $m->getTo()), true)
                && ($subjectContains === null || str_contains((string) $m->getSubject(), $subjectContains)),
        ));
    }
}
