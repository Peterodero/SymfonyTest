<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * EmergencyController — Symfony equivalent of controllers/emergencyController.js.
 */
#[Route('/emergency', name: 'emergency_')]
class EmergencyController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ApiResponseService     $response,
    ) {}

    // ─── POST /api/v1/emergency ───────────────────────────────────────────────

    #[Route('', name: 'trigger', methods: ['POST'])]
    public function triggerEmergency(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();
        $data = $request->toArray();

        $type     = $data['type'] ?? 'medical_emergency';
        $location = $data['location'] ?? [];
        $address  = $location['address'] ?? 'Unknown';

        // Log the emergency as a system notification (same approach as Node app)
        $notification = new Notification();
        $notification->setUser($user);
        $notification->setTitle('Emergency Alert Triggered');
        $notification->setMessage("Emergency type: {$type}. Location: {$address}. Responders have been notified.");
        $notification->setNotificationType('system');
        $notification->setChannel('in_app');

        $this->em->persist($notification);
        $this->em->flush();

        // TODO: In production — call ambulance dispatch API, SMS emergency contacts

        return $this->response->success([
            'alertId'             => 'EMG-' . time(),
            'respondersDispatched'=> true,
            'estimatedArrival'    => '8 minutes',
            'emergencyNumber'     => '999',
        ], 'Emergency alert triggered');
    }

    // ─── GET /api/v1/emergency/history ───────────────────────────────────────

    #[Route('/history', name: 'history', methods: ['GET'])]
    public function getEmergencyHistory(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $alerts = $this->em->getRepository(Notification::class)
            ->createQueryBuilder('n')
            ->where('n.user = :user')
            ->andWhere('n.notificationType = :type')
            ->andWhere('n.title LIKE :title')
            ->setParameter('user', $user)
            ->setParameter('type', 'system')
            ->setParameter('title', '%Emergency%')
            ->orderBy('n.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return $this->response->success([
            'alerts' => array_map(fn(Notification $n) => [
                'id'        => $n->getId(),
                'title'     => $n->getTitle(),
                'message'   => $n->getMessage(),
                'createdAt' => $n->getCreatedAt()->format(\DateTime::ATOM),
            ], $alerts),
        ]);
    }
}
