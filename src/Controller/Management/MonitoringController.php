<?php

declare(strict_types=1);

namespace App\Controller\Management;

use App\Entity\User;
use App\Monitoring\AppEventLogger;
use App\Monitoring\LogSanitizer;
use App\Monitoring\MonitoringRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class MonitoringController extends AbstractController
{
    private const FRONTEND_EVENTS = [
        'js_unhandled_error' => ['error', 'ERROR', 'Erreur JavaScript'],
        'js_unhandled_rejection' => ['error', 'ERROR', 'Promesse JavaScript rejetée'],
        'network_interrupted' => ['network', 'WARNING', 'Connexion interrompue'],
        'network_restored' => ['network', 'INFO', 'Connexion rétablie'],
        'offline_request_failed' => ['network', 'WARNING', 'Action interrompue hors connexion'],
        'http_5xx' => ['error', 'ERROR', 'Erreur HTTP serveur'],
        'request_timeout' => ['network', 'WARNING', 'Délai de réponse dépassé'],
        'fetch_failed' => ['api', 'ERROR', 'Échec de communication avec le serveur'],
        'page_view' => ['activity', 'INFO', 'Page consultée'],
        'resource_load_failed' => ['error', 'WARNING', 'Ressource de page indisponible'],
    ];

    public function __construct(
        private readonly MonitoringRepository $monitoring,
        private readonly AppEventLogger $events,
        private readonly LogSanitizer $sanitizer,
        private readonly CacheItemPoolInterface $cache,
        private readonly CsrfTokenManagerInterface $csrfTokens,
        private readonly string $secret,
        private readonly string $alertRecipient,
    ) {}

    #[Route('/admin/supervision', name: 'monitoring_index', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function index(Request $request): Response
    {
        $ready = $this->monitoring->isReady();
        $filters = $this->filters($request);
        $page = max(1, $request->query->getInt('page', 1));

        return $this->render('interfaces_admin/monitoring/index.html.twig', [
            'monitoring_ready' => $ready,
            'dashboard' => $ready ? $this->monitoring->dashboard() : null,
            'events_page' => $ready ? $this->monitoring->events($filters, $page, 25) : null,
            'filters' => $filters,
        ]);
    }

    #[Route('/admin/supervision/events', name: 'monitoring_events', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function events(Request $request): JsonResponse
    {
        if (!$this->monitoring->isReady()) {
            return $this->json(['success' => false, 'message' => 'Le stockage de supervision doit être initialisé.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $result = $this->monitoring->events($this->filters($request), max(1, $request->query->getInt('page', 1)), 25);
        $result['html'] = $this->renderView('interfaces_admin/monitoring/_events.html.twig', ['events_page' => $result, 'filters' => $this->filters($request)]);

        return $this->json($result, Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/admin/supervision/data', name: 'monitoring_data', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function data(): JsonResponse
    {
        if (!$this->monitoring->isReady()) {
            return $this->json(['success' => false, 'message' => 'Le stockage de supervision doit être initialisé.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->json($this->monitoring->dashboard(), Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/admin/supervision/event/{uuid}', name: 'monitoring_event_detail', requirements: ['uuid' => '[a-fA-F0-9-]{36}'], methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function event(string $uuid): JsonResponse
    {
        if (!$this->monitoring->isReady()) {
            return $this->json(['success' => false, 'message' => 'Le stockage de supervision doit être initialisé.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $event = $this->monitoring->event($uuid);
        if ($event === null) {
            return $this->json(['success' => false, 'message' => 'Événement introuvable.'], Response::HTTP_NOT_FOUND);
        }
        $userAgent = (string) ($event['user_agent'] ?? '');
        $event['browser'] = match (true) {
            preg_match('/Edg\//i', $userAgent) === 1 => 'Microsoft Edge',
            preg_match('/Firefox\//i', $userAgent) === 1 => 'Firefox',
            preg_match('/Chrome\//i', $userAgent) === 1 => 'Chrome',
            preg_match('/Safari\//i', $userAgent) === 1 => 'Safari',
            $userAgent !== '' => 'Navigateur non identifié',
            default => null,
        };
        $event['device'] = $userAgent === '' ? null : (preg_match('/mobile|android|iphone|ipad/i', $userAgent) === 1 ? 'Mobile / tablette' : 'Ordinateur');

        return $this->json([
            'html' => $this->renderView('interfaces_admin/monitoring/_event_detail.html.twig', [
                'event' => $event,
                'resolve_token' => $this->csrfTokens->getToken('resolve_monitoring_'.$event['incident_signature'])->getValue(),
                'note_token' => $this->csrfTokens->getToken('note_monitoring_'.$event['incident_signature'])->getValue(),
            ]),
        ], Response::HTTP_OK, ['Cache-Control' => 'no-store']);
    }

    #[Route('/admin/supervision/incident/{signature}/resolve', name: 'monitoring_resolve', requirements: ['signature' => '[a-f0-9]{64}'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function resolve(string $signature, Request $request): JsonResponse
    {
        if (!$this->isCsrfTokenValid('resolve_monitoring_'.$signature, $request->request->getString('_token'))) {
            return $this->json(['success' => false, 'message' => 'La confirmation a expiré. Actualisez le panneau.'], Response::HTTP_FORBIDDEN);
        }
        if (!$this->monitoring->isReady()) {
            return $this->json(['success' => false, 'message' => 'Le stockage de supervision est indisponible.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        $user = $this->getUser();
        if (!$this->monitoring->incidentExists($signature)) {
            return $this->json(['success' => false, 'message' => 'Incident introuvable.'], Response::HTTP_NOT_FOUND);
        }
        $affected = $this->monitoring->resolve($signature, $user instanceof User ? (int) $user->getId() : 0);
        $this->events->record([
            'code' => 'incident_resolved',
            'category' => 'audit',
            'severity' => 'NOTICE',
            'title' => 'Incident marqué comme résolu',
            'description' => 'Un administrateur a clôturé un incident de supervision.',
            'source' => 'audit',
            'metadata' => ['affectedEvents' => $affected],
        ]);

        return $this->json(['success' => true, 'message' => 'Incident marqué comme résolu.', 'affected' => $affected]);
    }

    #[Route('/admin/supervision/incident/{signature}/note', name: 'monitoring_note', requirements: ['signature' => '[a-f0-9]{64}'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function note(string $signature, Request $request): JsonResponse
    {
        if (!$this->monitoring->isReady()) {
            return $this->json(['success' => false, 'message' => 'Le stockage de supervision est indisponible.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        if (!$this->isCsrfTokenValid('note_monitoring_'.$signature, $request->request->getString('_token'))) {
            return $this->json(['success' => false, 'message' => 'La confirmation a expiré. Actualisez le panneau.'], Response::HTTP_FORBIDDEN);
        }
        $note = $this->sanitizer->text($request->request->getString('note'), 1000);
        if ($note === '') {
            return $this->json(['success' => false, 'message' => 'Saisissez une note avant de l’ajouter.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $user = $this->getUser();
        if (!$this->monitoring->incidentExists($signature)) {
            return $this->json(['success' => false, 'message' => 'Incident introuvable.'], Response::HTTP_NOT_FOUND);
        }
        $this->monitoring->addNote(
            $signature,
            $user instanceof User ? $user->getId() : null,
            $user instanceof User ? $this->sanitizer->text($user->getNomResponsable() ?? '', 170) : null,
            $note,
        );

        return $this->json(['success' => true, 'message' => 'Note ajoutée.', 'notes' => $this->monitoring->notes($signature)]);
    }

    #[Route('/admin/supervision/incident/{signature}/status', name: 'monitoring_incident_status', requirements: ['signature' => '[a-f0-9]{64}'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function incidentStatus(string $signature, Request $request): JsonResponse
    {
        if (!$this->monitoring->isReady()) {
            return $this->json(['success' => false, 'message' => 'Le stockage de supervision est indisponible.'], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $status = $request->request->getString('status');
        if (!$this->isCsrfTokenValid('resolve_monitoring_'.$signature, $request->request->getString('_token'))) {
            return $this->json(['success' => false, 'message' => 'La confirmation a expiré. Actualisez le panneau.'], Response::HTTP_FORBIDDEN);
        }
        if (!in_array($status, ['open', 'in_progress'], true)) {
            return $this->json(['success' => false, 'message' => 'Le statut demandé est invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!$this->monitoring->incidentExists($signature)) {
            return $this->json(['success' => false, 'message' => 'Incident introuvable.'], Response::HTTP_NOT_FOUND);
        }
        $this->monitoring->updateIncidentStatus($signature, $status);
        $this->events->record([
            'code' => 'incident_status_changed',
            'category' => 'audit',
            'severity' => 'NOTICE',
            'title' => 'Incident pris en charge',
            'description' => 'Un administrateur a modifié le statut de suivi d’un incident.',
            'source' => 'audit',
            'metadata' => ['status' => $status],
        ]);

        return $this->json(['success' => true, 'message' => 'Statut de l’incident mis à jour.']);
    }

    #[Route('/admin/supervision/configuration', name: 'monitoring_configuration', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function configuration(): Response
    {
        if (!$this->monitoring->isReady()) {
            return $this->render('interfaces_admin/monitoring/configuration.html.twig', [
                'monitoring_ready' => false,
                'settings' => [],
                'alert_recipient_configured' => trim($this->alertRecipient) !== '',
            ]);
        }

        return $this->render('interfaces_admin/monitoring/configuration.html.twig', [
            'monitoring_ready' => true,
            'settings' => $this->monitoring->settings(),
            'alert_recipient_configured' => trim($this->alertRecipient) !== '',
        ]);
    }

    #[Route('/admin/supervision/configuration', name: 'monitoring_configuration_save', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function saveConfiguration(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('monitoring_configuration', $request->request->getString('_token'))) {
            $this->addFlash('error', 'La confirmation a expiré. Actualisez la page avant d’enregistrer.');

            return $this->redirectToRoute('monitoring_configuration');
        }
        if (!$this->monitoring->isReady()) {
            $this->addFlash('error', 'Le journal de supervision doit être initialisé avant de modifier ses réglages.');

            return $this->redirectToRoute('monitoring_configuration');
        }

        $keys = [
            'alert_window_minutes', 'alert_critical', 'alert_http_5xx', 'alert_login_failures',
            'alert_database_errors', 'alert_slow_requests', 'alert_cooldown_minutes',
            'retention_activity_days', 'retention_audit_days',
        ];
        $settings = [];
        foreach ($keys as $key) {
            $raw = $request->request->getString($key);
            if (!preg_match('/^\d{1,5}$/', $raw)) {
                $this->addFlash('error', 'Saisissez uniquement des nombres entiers valides.');

                return $this->redirectToRoute('monitoring_configuration');
            }
            $settings[$key] = (int) $raw;
        }
        try {
            $this->monitoring->saveSettings($settings);
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());

            return $this->redirectToRoute('monitoring_configuration');
        } catch (\Throwable) {
            $this->addFlash('error', 'Les réglages n’ont pas pu être enregistrés. Réessayez dans un instant.');

            return $this->redirectToRoute('monitoring_configuration');
        }

        $this->events->record([
            'code' => 'monitoring_configuration_updated',
            'category' => 'audit',
            'severity' => 'NOTICE',
            'title' => 'Configuration de la supervision modifiée',
            'description' => 'Les seuils d’alerte et durées de conservation ont été mis à jour.',
            'source' => 'audit',
            'metadata' => $settings,
        ]);
        $this->addFlash('success', 'Les réglages de supervision ont été enregistrés.');

        return $this->redirectToRoute('monitoring_configuration');
    }

    #[Route('/admin/supervision/export.csv', name: 'monitoring_export', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function export(Request $request): Response
    {
        if (!$this->monitoring->isReady()) {
            throw $this->createNotFoundException('Le stockage de supervision doit être initialisé.');
        }
        $rows = $this->monitoring->exportRows($this->filters($request));
        $response = new StreamedResponse(function () use ($rows): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Date', 'Gravité', 'Catégorie', 'Événement', 'Utilisateur', 'Module', 'Route', 'HTTP', 'Durée requête (ms)', 'Durée coupure (ms)', 'Source', 'Corrélation']);
            $spreadsheetSafe = static function (mixed $value): mixed {
                if (!is_string($value)) return $value;
                return preg_match('/^\s*[=+@-]/u', $value) ? "'".$value : $value;
            };
            foreach ($rows as $row) {
                fputcsv($output, [
                    ...array_map($spreadsheetSafe, [
                        $row['occurred_at'], $row['severity'], $row['category'], $row['title'], $row['user_name'],
                        $row['module'], $row['route'] ?? $row['url'], $row['http_status'], $row['duration_ms'], $row['downtime_duration_ms'], $row['source'], $row['correlation_id'],
                    ]),
                ]);
            }
            fclose($output);
            $this->events->record([
                'code' => 'monitoring_export_completed',
                'category' => 'audit',
                'severity' => 'NOTICE',
                'title' => 'Export du journal de supervision',
                'description' => 'Un export CSV filtré a été généré.',
                'source' => 'audit',
                'metadata' => ['rowCount' => count($rows)],
            ]);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="symboost-supervision.csv"');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    /** Same-origin, bounded, allow-listed ingestion for queued browser diagnostics; identity is always resolved server-side. */
    #[Route('/supervision/collect', name: 'monitoring_collect', methods: ['POST'])]
    public function collect(Request $request): JsonResponse
    {
        if ($request->headers->get('Sec-Fetch-Site') === 'cross-site') {
            return $this->json(['success' => false], Response::HTTP_FORBIDDEN);
        }
        $origin = $request->headers->get('Origin');
        if ($origin === null || rtrim($origin, '/') !== rtrim($request->getSchemeAndHttpHost(), '/')) {
            return $this->json(['success' => false], Response::HTTP_FORBIDDEN);
        }
        if (!$request->headers->get('Content-Type') || !str_starts_with(strtolower($request->headers->get('Content-Type')), 'application/json')) {
            return $this->json(['success' => false], Response::HTTP_UNSUPPORTED_MEDIA_TYPE);
        }
        $declaredLength = (int) $request->headers->get('Content-Length', 0);
        if ($declaredLength > 65536) {
            return $this->json(['success' => false], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
        $bodyContent = $request->getContent(true);
        $body = is_resource($bodyContent)
            ? stream_get_contents($bodyContent, 65537)
            : (is_string($bodyContent) ? substr($bodyContent, 0, 65537) : '');
        if (!is_string($body) || strlen($body) > 65536) {
            return $this->json(['success' => false], Response::HTTP_REQUEST_ENTITY_TOO_LARGE);
        }
        $identity = $request->hasSession() ? $request->getSession()->getId() : ($request->getClientIp() ?? 'unknown');
        $rateKey = 'monitoring-ingest-'.hash_hmac('sha256', $identity, $this->secret);
        $rateItem = $this->cache->getItem($rateKey);
        $count = (int) ($rateItem->isHit() ? $rateItem->get() : 0);
        if ($count >= 120) {
            return $this->json(['success' => false], Response::HTTP_TOO_MANY_REQUESTS, ['Cache-Control' => 'no-store']);
        }
        $consumeRate = function (int $amount) use ($rateItem, &$count): void {
            $count = min(120, $count + max(1, $amount));
            $rateItem->set($count);
            $rateItem->expiresAfter(60);
            $this->cache->save($rateItem);
        };

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            $consumeRate(1);
            return $this->json(['success' => false, 'message' => 'Lot d’événements invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $items = array_is_list($decoded) ? $decoded : [$decoded];
        if (!$items || count($items) > 20) {
            $consumeRate(min(20, count($items)));
            return $this->json(['success' => false, 'message' => 'Lot d’événements invalide.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $allowedItems = min(count($items), 120 - $count);
        if ($allowedItems < 1) {
            return $this->json(['success' => false], Response::HTTP_TOO_MANY_REQUESTS, ['Cache-Control' => 'no-store']);
        }
        $consumeRate($allowedItems);
        if (!$this->monitoring->isReady()) {
            return $this->json(['success' => false], Response::HTTP_SERVICE_UNAVAILABLE, ['Cache-Control' => 'no-store']);
        }
        $accepted = 0;
        $acceptedIds = [];
        foreach (array_slice($items, 0, $allowedItems) as $item) {
            if (!is_array($item) || !isset(self::FRONTEND_EVENTS[$item['code'] ?? ''])) {
                continue;
            }
            [$category, $severity, $title] = self::FRONTEND_EVENTS[$item['code']];
            $occurredAt = null;
            if (isset($item['occurredAt']) && is_string($item['occurredAt'])) {
                try {
                    $candidate = new \DateTimeImmutable($item['occurredAt']);
                    $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
                    if ($candidate <= $now->modify('+3 minutes') && $candidate >= $now->modify('-30 days')) {
                        $occurredAt = $candidate;
                    }
                } catch (\Throwable) {
                    // Invalid client timestamps fall back to server receive time.
                }
            }
            $metadata = [];
            foreach (['exceptionName', 'status', 'durationMs', 'downtimeDurationMs', 'line', 'pagePath', 'offline'] as $key) {
                if (isset($item['metadata'][$key]) && is_scalar($item['metadata'][$key])) {
                    $metadata[$key] = $item['metadata'][$key];
                }
            }
            if (isset($item['metadata']['file']) && is_string($item['metadata']['file'])) {
                $metadata['file'] = basename(str_replace('\\', '/', $item['metadata']['file']));
            }
            $id = $this->events->record([
                'event_uuid' => $item['id'] ?? null,
                'occurred_at' => $occurredAt,
                'category' => $category,
                'severity' => $severity,
                'code' => $item['code'],
                'title' => $title,
                'description' => null,
                'route' => isset($metadata['pagePath']) && is_string($metadata['pagePath']) ? $this->sanitizer->path($metadata['pagePath']) : null,
                'http_status' => isset($metadata['status']) ? (int) $metadata['status'] : null,
                'duration_ms' => isset($metadata['downtimeDurationMs'])
                    ? null
                    : (isset($metadata['durationMs']) ? (int) $metadata['durationMs'] : null),
                'downtime_duration_ms' => isset($metadata['downtimeDurationMs']) ? (int) $metadata['downtimeDurationMs'] : null,
                'source' => 'frontend',
                'correlation_id' => $item['correlationId'] ?? null,
                'metadata' => $metadata,
                'request' => $request,
                'url' => isset($metadata['pagePath']) && is_string($metadata['pagePath']) ? $metadata['pagePath'] : null,
            ]);
            if ($id !== null) {
                ++$accepted;
                $acceptedIds[] = $id;
            }
        }

        return $this->json(['success' => true, 'accepted' => $accepted, 'acceptedIds' => $acceptedIds], Response::HTTP_ACCEPTED, ['Cache-Control' => 'no-store']);
    }

    private function filters(Request $request): array
    {
        $allowed = [
            'category' => ['activity', 'network', 'error', 'security', 'performance', 'database', 'api', 'system', 'audit', 'communication'],
            'severity' => ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL'],
            'source' => ['frontend', 'backend', 'system', 'audit'],
            'incident_status' => ['open', 'in_progress', 'resolved'],
        ];
        $filters = [];
        foreach ($allowed as $key => $values) {
            $value = $request->query->getString($key);
            $filters[$key] = in_array($value, $values, true) ? $value : '';
        }
        $filters['search'] = $this->sanitizer->text($request->query->getString('q'), 100);
        $filters['sort'] = in_array($request->query->getString('sort'), ['date', 'severity', 'category', 'event', 'user', 'module', 'duration', 'status'], true)
            ? $request->query->getString('sort')
            : 'date';
        $filters['direction'] = $request->query->getString('direction') === 'asc' ? 'asc' : 'desc';
        $rawUserId = $request->query->getString('user_id');
        $filters['user_id'] = ctype_digit($rawUserId) ? (int) $rawUserId : null;
        $rawSession = strtolower($request->query->getString('session'));
        $filters['session_hash'] = preg_match('/^[a-f0-9]{64}$/', $rawSession) ? $rawSession : null;
        $filters['module'] = $this->sanitizer->text($request->query->getString('module'), 100);
        $filters['route'] = $this->sanitizer->text($request->query->getString('route'), 180);
        $rawStatus = $request->query->getString('http_status');
        $filters['http_status'] = preg_match('/^[1-5]\d\d$/', $rawStatus) ? (int) $rawStatus : null;
        foreach (['from' => '00:00:00', 'to' => '23:59:59'] as $key => $time) {
            $raw = $request->query->getString($key);
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new \DateTimeZone('Europe/Paris'));
            $filters[$key] = $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $raw
                ? $date->setTime(...array_map('intval', explode(':', $time)))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')
                : '';
        }

        return $filters;
    }
}
