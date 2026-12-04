<?php

namespace App\Controller\Admin;

use App\Controller\ApiController;
use App\Export\IsoAccessRegisterExport;
use App\Http\Presenter;
use App\Repository\AccessRequestRepository;
use App\Service\AccessRequestService;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Every request in the system, with filters. */
#[Route('/api/admin/requests')]
class RequestAdminController extends ApiController
{
    public function __construct(
        private readonly AccessRequestRepository $requests,
        private readonly AccessRequestService $service,
        private readonly Presenter $presenter,
        private readonly IsoAccessRegisterExport $isoExport,
        private readonly ClockInterface $clock,
    ) {
    }

    #[Route('', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $perPage = min(100, max(5, $request->query->getInt('perPage', 25)));
        $result = $this->requests->search($this->filters($request), $this->service->today(), $page, $perPage);

        return $this->json([
            'requests' => $this->presenter->requests($result['items'], $this->currentUser()),
            'total' => $result['total'],
            'page' => $page,
            'perPage' => $perPage,
        ]);
    }

    #[Route('/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $request = $this->found($this->requests->find($id), 'Request');
        $this->service->delete($request, $this->currentUser());

        return $this->json(['ok' => true]);
    }

    #[Route('/export', methods: ['GET'])]
    public function export(Request $request): Response
    {
        $items = $this->requests->search($this->filters($request), $this->service->today(), perPage: null)['items'];
        $today = $this->service->today();

        $response = new StreamedResponse(function () use ($items, $today): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['ID', 'Environment', 'Application', 'Requester', 'Requester email', 'Responsible', 'Status', 'Overdue', 'End date', 'Description', 'Requested at', 'Decided at', 'Decision note', 'Closed at', 'Close note', 'Reminders', 'Deleted at'], escape: '');
            foreach ($items as $r) {
                fputcsv($out, [
                    $r->getId(),
                    $r->getEnvironment()->getName(),
                    $r->getApplication()->getName(),
                    $r->getRequester()->getName(),
                    $r->getRequester()->getEmail(),
                    $r->getApprover()->getName(),
                    $r->getStatus()->value,
                    $r->isOverdue($today) ? 'yes' : 'no',
                    $r->getEndDate()->format('Y-m-d'),
                    self::safeCell($r->getDescription()),
                    $r->getCreatedAt()->format('Y-m-d H:i'),
                    $r->getDecidedAt()?->format('Y-m-d H:i'),
                    self::safeCell($r->getDecisionNote()),
                    $r->getClosedAt()?->format('Y-m-d H:i'),
                    self::safeCell($r->getCloseNote()),
                    $r->getReminderCount(),
                    $r->getDeletedAt()?->format('Y-m-d H:i'),
                ], escape: '');
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="access-requests-'.$today->format('Y-m-d').'.csv"');

        return $response;
    }

    /** The access control register as an Excel workbook for ISO/IEC 42001 evidence, with the same filters as the list. */
    #[Route('/export-iso', methods: ['GET'])]
    public function exportIso(Request $request): Response
    {
        // The ISO register never includes deleted requests.
        $filters = $this->filters($request);
        $filters['includeDeleted'] = false;
        $today = $this->service->today();
        $items = $this->requests->search($filters, $today, perPage: null)['items'];

        $path = tempnam(sys_get_temp_dir(), 'gatekeeper-iso-');
        if ($path === false) {
            throw new \RuntimeException('Cannot create a temporary file for the export.');
        }
        try {
            $this->isoExport->write($path, $items, $filters, $this->currentUser(), $this->clock->now(), $today);
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'access-control-register-iso42001-'.$today->format('Y-m-d').'.xlsx');
        $response->deleteFileAfterSend();

        return $response;
    }

    /** Stops spreadsheet apps from running user text as a formula. */
    private static function safeCell(?string $value): ?string
    {
        return $value !== null && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }

    private function filters(Request $request): array
    {
        $q = $request->query;
        $date = static function (?string $value): ?\DateTimeImmutable {
            if ($value === null || $value === '') {
                return null;
            }
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $d === false ? null : $d;
        };

        return [
            'environment' => $q->getInt('environment') ?: null,
            'application' => $q->getInt('application') ?: null,
            'user' => $q->getInt('user') ?: null,
            'approver' => $q->getInt('approver') ?: null,
            'status' => $q->getString('status') ?: null,
            'from' => $date($q->getString('from')),
            'to' => $date($q->getString('to')),
            'q' => trim($q->getString('q')) ?: null,
            'includeDeleted' => $q->getBoolean('includeDeleted'),
        ];
    }
}
