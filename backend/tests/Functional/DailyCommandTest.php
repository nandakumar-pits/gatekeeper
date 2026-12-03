<?php

namespace App\Tests\Functional;

use App\Enum\RequestStatus;
use App\Service\AccessRequestService;
use App\Tests\Support\ApiTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class DailyCommandTest extends ApiTestCase
{
    private function runDaily(): string
    {
        $tester = new CommandTester((new Application($this->client->getKernel()))->find('app:requests:daily'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }

    private function reminders(string $email): int
    {
        return \count($this->mailsTo($email, 'Action needed'));
    }

    public function testExpiresPendingAndRemindsUntilClosed(): void
    {
        $alice = $this->user('alice@example.com', 'Alice');
        $dan = $this->user('dan@example.com', 'Dan');
        $bob = $this->user('bob@example.com', 'Bob');
        $uat = $this->environment('uat');
        $pma = $this->application('PhpMyAdmin');
        $github = $this->application('GitHub');
        $this->responsible($uat, $pma, $bob);
        $this->responsible($uat, $github, $bob);

        /** @var AccessRequestService $service */
        $service = static::getContainer()->get(AccessRequestService::class);
        $pending = $service->create($alice, $uat->getId(), $pma->getId(), '2026-12-03', 'never decided');
        $one = $service->create($alice, $uat->getId(), $github->getId(), '2026-12-04', 'repo access');
        $two = $service->create($dan, $uat->getId(), $pma->getId(), '2026-12-04', 'db access');
        $service->approve($one, $bob, null);
        $service->approve($two, $bob, null);

        // The day after the pending request's end date it expires. The approved ones end today: no reminder yet.
        self::mockTime('2026-12-04 09:00:00');
        $output = $this->runDaily();
        self::assertStringContainsString('Expired 1 pending', $output);
        self::assertSame(RequestStatus::Expired, $pending->getStatus());
        self::assertCount(1, $this->mailsTo('alice@example.com', 'expired'));
        self::assertSame(0, $this->reminders('bob@example.com'));

        self::mockTime('2026-12-05 09:00:00');
        $output = $this->runDaily();
        self::assertStringContainsString('Expired 0 pending', $output);

        // One digest for both overdue grants.
        self::assertSame(1, $this->reminders('bob@example.com'));
        self::assertStringContainsString('#'.$one->getId(), $this->mailsTo('bob@example.com', 'Action needed')[0]->getHtmlBody());
        self::assertStringContainsString('#'.$two->getId(), $this->mailsTo('bob@example.com', 'Action needed')[0]->getHtmlBody());

        // Same day again: no second email.
        self::mockTime('2026-12-05 18:00:00');
        $this->runDaily();
        self::assertSame(1, $this->reminders('bob@example.com'));

        // Next day: reminded again, but only about what is still open.
        $service->close($one, $bob, 'removed');
        self::mockTime('2026-12-06 09:00:00');
        $this->runDaily();
        self::assertSame(2, $this->reminders('bob@example.com'));
        self::assertSame(2, $two->getReminderCount());
        self::assertSame(1, $one->getReminderCount());

        $service->close($two, $bob, 'removed');
        self::mockTime('2026-12-07 09:00:00');
        $this->runDaily();
        self::assertSame(2, $this->reminders('bob@example.com'));
    }
}
