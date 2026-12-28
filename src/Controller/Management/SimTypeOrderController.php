<?php

namespace App\Controller\Management;

use App\Service\SimTypeDisplayOrder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\{Request, JsonResponse};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
final class SimTypeOrderController extends AbstractController
{
    #[Route('/app/sim-types/order', name: 'app_sim_type_order', methods: ['POST'])]
    public function save(Request $request, SimTypeDisplayOrder $order): JsonResponse
    {
        if (!$this->isCsrfTokenValid('sim_type_order', (string) $request->headers->get('X-CSRF-TOKEN'))) {
            return $this->json(['message' => 'Session expirée. Rechargez la page.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        $before = $data['before'] ?? null;
        $after = $data['after'] ?? null;
        if (!is_array($before) || !is_array($after) || !array_is_list($before) || !array_is_list($after)
            || count($before) < 2 || count($before) > 2000 || count($before) !== count($after)) {
            return $this->json(['message' => 'Ordre invalide.'], 400);
        }
        foreach (array_merge($before, $after) as $id) {
            if (!is_int($id) || $id < 1) return $this->json(['message' => 'Identifiant invalide.'], 400);
        }
        $sortedBefore = $before; $sortedAfter = $after;
        sort($sortedBefore); sort($sortedAfter);
        if ($sortedBefore !== $sortedAfter || count(array_unique($before)) !== count($before)) {
            return $this->json(['message' => 'Liste de types invalide.'], 400);
        }
        $saved = $order->reorder($before, $after);
        return $saved ? $this->json(['success' => true]) : $this->json(['message' => 'L’ordre a changé ailleurs. Rechargez la page.'], 409);
    }
}
