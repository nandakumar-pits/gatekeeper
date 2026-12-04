<?php

namespace App\Tests\Functional;

use App\Tests\Support\ApiTestCase;

class RequestLifecycleTest extends ApiTestCase
{
    private int $uat;
    private int $pma;
    private int $prod;

    protected function setUp(): void
    {
        parent::setUp();
        $alice = $this->user('alice@example.com', 'Alice');
        $bob = $this->user('bob@example.com', 'Bob');
        $this->user('carol@example.com', 'Carol');
        $uat = $this->environment('uat');
        $prod = $this->environment('production');
        $pma = $this->application('PhpMyAdmin');
        $this->responsible($uat, $pma, $bob);
        $this->uat = $uat->getId();
        $this->prod = $prod->getId();
        $this->pma = $pma->getId();
    }

    private function requestAccess(string $endDate = '2026-12-10', ?int $env = null): array
    {
        return $this->api('POST', '/api/requests', [
            'environmentId' => $env ?? $this->uat,
            'applicationId' => $this->pma,
            'endDate' => $endDate,
            'description' => 'Debug ticket FG-123',
        ]);
    }

    public function testCatalogOnlyListsCombinationsWithAResponsiblePerson(): void
    {
        $this->loginAs('alice@example.com');
        $catalog = $this->api('GET', '/api/catalog');

        self::assertCount(1, $catalog['environments']);
        self::assertSame('uat', $catalog['environments'][0]['name']);
        self::assertSame('Bob', $catalog['environments'][0]['applications'][0]['approver']['name']);
    }

    public function testApplicationLimitedToEnvironments(): void
    {
        $admin = 'admin@example.com';
        $this->loginAs($admin);
        // Limit PhpMyAdmin to production: uat (which has a responsible person) no longer applies.
        $res = $this->api('PUT', '/api/admin/applications/'.$this->pma, ['environmentIds' => [$this->prod]]);
        self::assertSame([$this->prod], $res['application']['environmentIds']);

        // The uat responsibility was dropped, and assigning one on uat is refused.
        $matrix = $this->api('GET', '/api/admin/responsibilities');
        self::assertSame([], $matrix['assignments']);
        $carol = $this->em->getRepository(\App\Entity\User::class)->findOneBy(['email' => 'carol@example.com']);
        $this->api('PUT', '/api/admin/responsibilities', ['environmentId' => $this->uat, 'applicationId' => $this->pma, 'userId' => $carol->getId()]);
        self::assertResponseStatusCodeSame(422);
        $this->api('PUT', '/api/admin/responsibilities', ['environmentId' => $this->prod, 'applicationId' => $this->pma, 'userId' => $carol->getId()]);
        self::assertResponseIsSuccessful();

        $this->loginAs('alice@example.com');
        $catalog = $this->api('GET', '/api/catalog');
        self::assertSame(['production'], array_column($catalog['environments'], 'name'));
        $this->requestAccess(env: $this->uat);
        self::assertResponseStatusCodeSame(422);
        $this->requestAccess(env: $this->prod);
        self::assertResponseStatusCodeSame(201);
    }

    public function testApplicationWithNoEnvironmentsAppliesToAll(): void
    {
        $this->loginAs('admin@example.com');
        $this->api('PUT', '/api/admin/applications/'.$this->pma, ['environmentIds' => [$this->prod]]);
        $res = $this->api('PUT', '/api/admin/applications/'.$this->pma, ['environmentIds' => []]);
        self::assertSame([], $res['application']['environmentIds']);

        $created = $this->api('POST', '/api/admin/applications', ['name' => 'GitHub', 'environmentIds' => [$this->uat]]);
        self::assertSame([$this->uat], $created['application']['environmentIds']);
        $this->api('POST', '/api/admin/applications', ['name' => 'Jira', 'environmentIds' => [99999]]);
        self::assertResponseStatusCodeSame(422);
    }

    public function testFullLifecycle(): void
    {
        $this->loginAs('alice@example.com');
        $created = $this->requestAccess();
        self::assertResponseStatusCodeSame(201);
        $id = $created['request']['id'];
        self::assertSame('pending', $created['request']['status']);
        self::assertSame('Bob', $created['request']['approver']['name']);
        self::assertFalse($created['request']['can']['approve'], 'The requester cannot approve');
        self::assertTrue($created['request']['can']['cancel']);

        $mail = $this->mailsTo('bob@example.com', 'Access request');
        self::assertCount(1, $mail);
        self::assertStringContainsString('http://gatekeeper.test/requests/'.$id, $mail[0]->getHtmlBody());

        // One open request per combination.
        $this->requestAccess();
        self::assertResponseStatusCodeSame(409);

        // Requester cannot decide.
        $this->api('POST', "/api/requests/$id/approve");
        self::assertResponseStatusCodeSame(403);

        // Someone unrelated cannot even see it.
        $this->loginAs('carol@example.com');
        $this->api('GET', "/api/requests/$id");
        self::assertResponseStatusCodeSame(403);

        $this->loginAs('bob@example.com');
        $approvals = $this->api('GET', '/api/approvals');
        self::assertSame($id, $approvals['requests'][0]['id']);
        self::assertTrue($approvals['requests'][0]['can']['approve']);

        $approved = $this->api('POST', "/api/requests/$id/approve", ['note' => 'Read-only user created']);
        self::assertResponseIsSuccessful();
        self::assertSame('approved', $approved['request']['status']);
        self::assertTrue($approved['request']['can']['close']);
        self::assertCount(1, $this->mailsTo('alice@example.com', 'approved'));

        // Cannot decide twice.
        $this->api('POST', "/api/requests/$id/reject");
        self::assertResponseStatusCodeSame(409);

        $this->loginAs('alice@example.com');
        $this->api('POST', "/api/requests/$id/close");
        self::assertResponseStatusCodeSame(403);

        $this->loginAs('bob@example.com');
        $closed = $this->api('POST', "/api/requests/$id/close", ['note' => 'User removed']);
        self::assertResponseIsSuccessful();
        self::assertSame('closed', $closed['request']['status']);
        self::assertSame(['created', 'approved', 'closed'], array_column($closed['request']['events'], 'action'));
        self::assertCount(1, $this->mailsTo('alice@example.com', 'Access closed'));

        // Once closed, a new request is allowed again.
        $this->loginAs('alice@example.com');
        $this->requestAccess();
        self::assertResponseStatusCodeSame(201);
    }

    public function testValidation(): void
    {
        $this->loginAs('alice@example.com');

        $this->requestAccess('2026-12-02');
        self::assertResponseStatusCodeSame(422);

        $this->requestAccess('2026-02-30');
        self::assertResponseStatusCodeSame(422);

        $error = $this->requestAccess('2026-12-10', $this->prod);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('No one is responsible', $error['error']);

        // Today is allowed as the last day.
        $this->requestAccess('2026-12-03');
        self::assertResponseStatusCodeSame(201);
    }

    public function testResponsiblePersonCanApproveTheirOwnRequest(): void
    {
        $this->loginAs('bob@example.com');
        $created = $this->requestAccess();
        self::assertResponseStatusCodeSame(201);
        $id = $created['request']['id'];
        self::assertTrue($created['request']['can']['approve']);

        $approved = $this->api('POST', "/api/requests/$id/approve");
        self::assertResponseIsSuccessful();
        self::assertSame('approved', $approved['request']['status']);
    }

    public function testRejectAndCancel(): void
    {
        $this->loginAs('alice@example.com');
        $id = $this->requestAccess()['request']['id'];
        $this->api('POST', "/api/requests/$id/cancel");
        self::assertResponseIsSuccessful();

        $id = $this->requestAccess()['request']['id'];
        $this->loginAs('bob@example.com');
        $rejected = $this->api('POST', "/api/requests/$id/reject", ['note' => 'Use the staging copy']);
        self::assertSame('rejected', $rejected['request']['status']);
        self::assertSame('Use the staging copy', $rejected['request']['decisionNote']);
        self::assertCount(1, $this->mailsTo('alice@example.com', 'rejected'));
    }

    public function testAdminCanApproveARequestOfTheResponsiblePerson(): void
    {
        $this->loginAs('bob@example.com');
        $id = $this->requestAccess()['request']['id'];

        $this->loginAs('admin@example.com');
        $this->api('POST', "/api/requests/$id/approve");
        self::assertResponseIsSuccessful();
    }

    public function testReassigningMovesOpenRequests(): void
    {
        $this->loginAs('alice@example.com');
        $id = $this->requestAccess()['request']['id'];

        $this->loginAs('admin@example.com');
        $users = array_column($this->api('GET', '/api/admin/users')['users'], 'id', 'email');
        $this->api('PUT', '/api/admin/responsibilities', [
            'environmentId' => $this->uat,
            'applicationId' => $this->pma,
            'userId' => $users['carol@example.com'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $this->mailsTo('carol@example.com', 'You are now responsible'));

        $this->loginAs('carol@example.com');
        $request = $this->api('GET', "/api/requests/$id")['request'];
        self::assertSame('Carol', $request['approver']['name']);
        self::assertTrue($request['can']['approve']);
        self::assertSame('reassigned', end($request['events'])['action']);

        // Bob no longer sees it.
        $this->loginAs('bob@example.com');
        $this->api('GET', "/api/requests/$id");
        self::assertResponseStatusCodeSame(403);
    }

    public function testAdminListFiltersAndExport(): void
    {
        $this->loginAs('alice@example.com');
        $this->requestAccess();

        $this->loginAs('admin@example.com');
        $all = $this->api('GET', '/api/admin/requests');
        self::assertSame(1, $all['total']);

        $none = $this->api('GET', '/api/admin/requests?status=approved');
        self::assertSame(0, $none['total']);

        $byEnv = $this->api('GET', '/api/admin/requests?environment='.$this->prod);
        self::assertSame(0, $byEnv['total']);

        $this->client->request('GET', '/api/admin/requests/export');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('PhpMyAdmin', $this->client->getInternalResponse()->getContent());
    }

    public function testDeletingAUserWithOpenWorkIsRefusedButHistoryUsersCanBeSoftDeleted(): void
    {
        $this->loginAs('alice@example.com');
        $this->requestAccess();
        $this->loginAs('admin@example.com');
        $users = array_column($this->api('GET', '/api/admin/users')['users'], 'id', 'email');
        // Bob is the responsible person (and has an open request): refused.
        $this->api('DELETE', '/api/admin/users/'.$users['bob@example.com']);
        self::assertResponseStatusCodeSame(409);

        // Carol has nothing: soft-deleted, gone from the list and unable to log in.
        $this->api('DELETE', '/api/admin/users/'.$users['carol@example.com']);
        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('carol@example.com', array_column($this->api('GET', '/api/admin/users')['users'], 'id', 'email'));
        self::assertNotNull($this->em->getRepository(\App\Entity\User::class)->findOneBy(['email' => 'carol@example.com']), 'The row stays');
        $this->client->getCookieJar()->clear();
        $this->api('POST', '/api/auth/request-otp', ['email' => 'carol@example.com']);
        self::assertSame([], $this->mailsTo('carol@example.com'), 'No login code for a deleted user');

        // Adding the same email again brings the user back.
        $this->loginAs('admin@example.com');
        $back = $this->api('POST', '/api/admin/users', ['email' => 'carol@example.com', 'name' => 'Carol B']);
        self::assertSame($users['carol@example.com'], $back['user']['id']);
        self::assertSame('Carol B', $back['user']['name']);
    }

    public function testOnlyTheRequesterCanEditAPendingRequest(): void
    {
        $this->loginAs('alice@example.com');
        $id = $this->requestAccess()['request']['id'];
        self::assertTrue($this->api('GET', "/api/requests/$id")['request']['can']['edit']);

        $res = $this->api('PUT', "/api/requests/$id", ['endDate' => '2026-12-20', 'description' => '  New reason  ']);
        self::assertResponseIsSuccessful();
        self::assertSame('2026-12-20', $res['request']['endDate']);
        self::assertSame('New reason', $res['request']['description']);
        $last = end($res['request']['events']);
        self::assertSame('edited', $last['action']);
        self::assertStringContainsString('2026-12-10 → 2026-12-20', $last['note']);
        // The environment and application stay, and so does the responsible person.
        self::assertSame('uat', $res['request']['environment']['name']);
        self::assertSame('Bob', $res['request']['approver']['name']);

        // Saving without changes adds no history; bad input is refused.
        $count = \count($res['request']['events']);
        $same = $this->api('PUT', "/api/requests/$id", ['endDate' => '2026-12-20', 'description' => 'New reason']);
        self::assertCount($count, $same['request']['events']);
        $this->api('PUT', "/api/requests/$id", ['endDate' => '2026-01-01', 'description' => 'x']);
        self::assertResponseStatusCodeSame(422);
        $this->api('PUT', "/api/requests/$id", ['endDate' => '2026-12-20', 'description' => ' ']);
        self::assertResponseStatusCodeSame(422);

        // Not the responsible person, not another user, not even an admin.
        foreach (['bob@example.com', 'carol@example.com', 'admin@example.com'] as $other) {
            $this->loginAs($other);
            $this->api('PUT', "/api/requests/$id", ['endDate' => '2026-12-21', 'description' => 'hijack']);
            self::assertTrue(\in_array($this->client->getResponse()->getStatusCode(), [403], true), $other);
        }

        // Once decided, it can no longer be edited.
        $this->loginAs('bob@example.com');
        $this->api('POST', "/api/requests/$id/approve");
        $this->loginAs('alice@example.com');
        self::assertFalse($this->api('GET', "/api/requests/$id")['request']['can']['edit']);
        $this->api('PUT', "/api/requests/$id", ['endDate' => '2026-12-25', 'description' => 'late change']);
        self::assertResponseStatusCodeSame(409);
    }

    public function testRequesterAndResponsiblePersonCanComment(): void
    {
        $this->loginAs('alice@example.com');
        $id = $this->requestAccess()['request']['id'];
        $res = $this->api('POST', "/api/requests/$id/comments", ['comment' => '  Need it for FG-123  ']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('Need it for FG-123', $res['request']['comments'][0]['body']);
        self::assertSame('Alice', $res['request']['comments'][0]['author']['name']);
        self::assertCount(1, $this->mailsTo('bob@example.com', 'New comment'), 'The responsible person is told');
        self::assertSame([], $this->mailsTo('alice@example.com', 'New comment'), 'The author is not');
        self::assertStringContainsString('Need it for FG-123', $this->mailsTo('bob@example.com', 'New comment')[0]->getHtmlBody());

        $this->loginAs('bob@example.com');
        $res = $this->api('POST', "/api/requests/$id/comments", ['comment' => 'Which database?']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Alice', 'Bob'], array_column(array_column($res['request']['comments'], 'author'), 'name'));
        self::assertCount(1, $this->mailsTo('alice@example.com', 'New comment'), 'The requester is told');
        self::assertTrue($this->api('GET', "/api/requests/$id")['request']['can']['comment']);

        $this->api('POST', "/api/requests/$id/comments", ['comment' => '   ']);
        self::assertResponseStatusCodeSame(422);
        $this->api('POST', "/api/requests/$id/comments", ['comment' => str_repeat('x', 2001)]);
        self::assertResponseStatusCodeSame(422);

        // Someone who is neither requester nor responsible cannot see or comment.
        $this->loginAs('carol@example.com');
        $this->api('POST', "/api/requests/$id/comments", ['comment' => 'Hi']);
        self::assertResponseStatusCodeSame(403);

        // Comments stay open after the request is decided, but not once it is deleted.
        $this->loginAs('bob@example.com');
        $this->api('POST', "/api/requests/$id/approve");
        $this->api('POST', "/api/requests/$id/comments", ['comment' => 'Approved, ping me when done']);
        self::assertResponseStatusCodeSame(201);
        $this->loginAs('admin@example.com');
        $this->api('DELETE', "/api/admin/requests/$id");
        $this->api('POST', "/api/requests/$id/comments", ['comment' => 'late']);
        self::assertResponseStatusCodeSame(403);
        self::assertCount(3, $this->api('GET', "/api/requests/$id")['request']['comments']);
    }

    public function testAdminSoftDeletesARequest(): void
    {
        $this->loginAs('alice@example.com');
        $id = $this->requestAccess()['request']['id'];
        $this->api('DELETE', "/api/admin/requests/$id");
        self::assertResponseStatusCodeSame(403, 'Only admins');

        $this->loginAs('admin@example.com');
        $this->api('DELETE', "/api/admin/requests/$id");
        self::assertResponseIsSuccessful();

        self::assertCount(0, $this->api('GET', '/api/admin/requests')['requests'], 'Hidden by default');
        $with = $this->api('GET', '/api/admin/requests?includeDeleted=1');
        self::assertCount(1, $with['requests']);
        self::assertNotNull($with['requests'][0]['deletedAt']);
        self::assertSame('admin@example.com', $with['requests'][0]['deletedBy']['email']);
        self::assertFalse($with['requests'][0]['can']['approve']);
        // The filter is back on after the query.
        self::assertCount(0, $this->api('GET', '/api/admin/requests')['requests']);
        // An admin can still open it; deleting twice is a 404.
        $this->api('GET', "/api/requests/$id");
        self::assertResponseIsSuccessful();
        $this->api('DELETE', "/api/admin/requests/$id");
        self::assertResponseStatusCodeSame(404);

        // The requester no longer sees it, and can request the same access again.
        $this->loginAs('alice@example.com');
        self::assertCount(0, $this->api('GET', '/api/requests/mine')['requests']);
        $this->api('GET', "/api/requests/$id");
        self::assertResponseStatusCodeSame(404);
        $this->requestAccess();
        self::assertResponseStatusCodeSame(201);

        // The CSV export follows the same checkbox.
        $this->loginAs('admin@example.com');
        $this->client->request('GET', '/api/admin/requests/export');
        self::assertSame(1, substr_count($this->client->getInternalResponse()->getContent(), "\n") - 1, 'Only the new request');
        $this->client->request('GET', '/api/admin/requests/export?includeDeleted=1');
        $csv = $this->client->getInternalResponse()->getContent();
        self::assertSame(2, substr_count($csv, "\n") - 1, 'Deleted one included');
    }

    public function testEnvironmentsAndApplicationsAreSoftDeleted(): void
    {
        $this->loginAs('alice@example.com');
        $this->requestAccess();
        $this->loginAs('admin@example.com');
        // Open request: refused.
        $this->api('DELETE', '/api/admin/applications/'.$this->pma);
        self::assertResponseStatusCodeSame(409);
        $this->api('DELETE', '/api/admin/environments/'.$this->uat);
        self::assertResponseStatusCodeSame(409);

        // Production has no requests: soft-deleted, hidden, can be added again.
        $this->api('DELETE', '/api/admin/environments/'.$this->prod);
        self::assertResponseIsSuccessful();
        self::assertSame(['uat'], array_column($this->api('GET', '/api/admin/environments')['environments'], 'name'));
        $this->api('PUT', '/api/admin/environments/'.$this->prod, ['name' => 'x']);
        self::assertResponseStatusCodeSame(404);
        $back = $this->api('POST', '/api/admin/environments', ['name' => 'production']);
        self::assertResponseStatusCodeSame(201);
        self::assertSame($this->prod, $back['environment']['id']);

        // Close the request, then the application can go; the request keeps its application.
        $id = $this->api('GET', '/api/admin/requests')['requests'][0]['id'];
        $this->api('POST', "/api/requests/$id/approve");
        $this->api('POST', "/api/requests/$id/close");
        $this->api('DELETE', '/api/admin/applications/'.$this->pma);
        self::assertResponseIsSuccessful();
        self::assertSame([], $this->api('GET', '/api/admin/applications')['applications']);
        self::assertSame('PhpMyAdmin', $this->api('GET', '/api/admin/requests')['requests'][0]['application']['name']);
        self::assertSame([], $this->api('GET', '/api/catalog')['environments']);
    }

    public function testIsoRegisterExport(): void
    {
        // Bob is responsible and approves his own request; Alice's request is approved by Bob and then closed.
        $this->loginAs('bob@example.com');
        $own = $this->requestAccess()['request']['id'];
        $this->api('POST', "/api/requests/$own/approve");
        $this->loginAs('alice@example.com');
        $other = $this->requestAccess()['request']['id'];
        $this->loginAs('bob@example.com');
        $this->api('POST', "/api/requests/$other/approve");
        $this->api('POST', "/api/requests/$other/close", ['note' => 'User removed']);

        $this->loginAs('alice@example.com');
        $this->client->request('GET', '/api/admin/requests/export-iso');
        self::assertResponseStatusCodeSame(403);

        $this->loginAs('admin@example.com');
        $this->client->request('GET', '/api/admin/requests/export-iso');
        self::assertResponseIsSuccessful();
        $response = $this->client->getInternalResponse();
        self::assertStringContainsString('spreadsheetml', $response->getHeader('Content-Type'));
        self::assertStringContainsString('.xlsx', $response->getHeader('Content-Disposition'));

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, $response->getContent());
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file));
        $workbook = $zip->getFromName('xl/workbook.xml');
        foreach (['Summary', 'Access register', 'Audit trail', 'Access owners', 'Users'] as $sheet) {
            self::assertStringContainsString('name="'.$sheet.'"', $workbook);
        }
        $register = $zip->getFromName('xl/worksheets/sheet2.xml');
        $trail = $zip->getFromName('xl/worksheets/sheet3.xml');
        $zip->close();
        unlink($file);

        foreach ([$workbook, $register, $trail] as $xml) {
            self::assertNotFalse(simplexml_load_string($xml), 'Each part is valid XML');
        }
        self::assertStringContainsString('PhpMyAdmin', $register);
        self::assertStringContainsString('Access removed', $register);
        self::assertStringContainsString('User removed', $trail);

        // Self-approved: "Yes" for Bob's own request, "No" for Alice's.
        $cells = simplexml_load_string($register);
        $selfApproved = [];
        foreach ($cells->sheetData->row as $row) {
            $values = [];
            foreach ($row->c as $c) {
                $values[preg_replace('/\d+/', '', (string) $c['r'])] = isset($c->is) ? (string) $c->is->t : (string) $c->v;
            }
            if (($values['A'] ?? '') !== 'Request ID') {
                $selfApproved[(int) $values['A']] = $values['P'] ?? null;
            }
        }
        self::assertSame([$other => 'No', $own => 'Yes'], $selfApproved);
    }

    public function testResponsibilitiesListOpenRequestCounts(): void
    {
        $this->loginAs('alice@example.com');
        $this->requestAccess();
        $this->loginAs('carol@example.com');
        $cancelled = $this->requestAccess()['request']['id'];
        $this->api('POST', "/api/requests/$cancelled/cancel");

        $this->loginAs('admin@example.com');
        $data = $this->api('GET', '/api/admin/responsibilities');
        self::assertSame([['environmentId' => $this->uat, 'applicationId' => $this->pma, 'count' => 1]], $data['openRequests']);
    }
}
