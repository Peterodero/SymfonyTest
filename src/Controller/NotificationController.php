<?php

namespace App\Controller;

use App\Entity\Notification;
use App\Entity\User;
use App\Repository\NotificationRepository;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * NotificationController — Symfony equivalent of controllers/notificationController.js.
 *
 * SYMFONY CONCEPT — Helper methods on the controller:
 * Private methods like formatTimestamp() live inside the controller class.
 * In Node, these were plain functions at the top of the file. In PHP/Symfony,
 * they become private methods — same idea, just object-oriented.
 */
#[Route('/notifications', name: 'notification_')]
class NotificationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface  $em,
        private readonly ApiResponseService      $response,
        private readonly NotificationRepository  $notificationRepo,
    ) {}

    // ─── GET /api/v1/notifications ────────────────────────────────────────────

    #[Route('', name: 'list', methods: ['GET'])]
    public function getNotifications(Request $request): JsonResponse
    {
        /** @var User $user */
        $user  = $this->getUser();
        $page  = (int) $request->query->get('page', 1);
        $limit = (int) $request->query->get('limit', 20);

        $notifications = $this->notificationRepo->findPaginatedForUser($user, $page, $limit);
        $unreadCount   = $this->notificationRepo->countUnread($user);

        // Group into sections by date (Today / Yesterday / date label)
        // Equivalent to the forEach sections grouping in Node
        $today     = (new \DateTime('today'))->format('Y-m-d');
        $yesterday = (new \DateTime('yesterday'))->format('Y-m-d');
        $sections  = [];

        foreach ($notifications as $n) {
            $dateStr = $n->getCreatedAt()->format('Y-m-d');
            $label   = match(true) {
                $dateStr === $today     => 'Today',
                $dateStr === $yesterday => 'Yesterday',
                default                 => $n->getCreatedAt()->format('F j'),  // e.g. "May 12"
            };

            if (!isset($sections[$label])) {
                $sections[$label] = [];
            }

            $sections[$label][] = [
                'id'            => $n->getId(),
                'type'          => $n->getNotificationType(),
                'title'         => $n->getTitle(),
                'message'       => $n->getMessage(),
                'channel'       => $n->getChannel(),
                'timestamp'     => $this->formatTimestamp($n->getCreatedAt()),
                'read'          => $n->isRead(),
                'referenceId'   => $n->getReferenceId(),
                'referenceType' => $n->getReferenceType(),
            ];
        }

        // Convert associative array to indexed array for JSON
        $sectionsList = array_map(
            fn($label, $items) => ['title' => $label, 'notifications' => $items],
            array_keys($sections),
            array_values($sections)
        );

        return $this->response->success([
            'sections'    => $sectionsList,
            'unreadCount' => $unreadCount,
        ]);
    }

    // ─── PATCH /api/v1/notifications/:notificationId/read ────────────────────

    #[Route('/{notificationId}/read', name: 'mark_read', methods: ['PATCH'])]
    public function markAsRead(string $notificationId): JsonResponse
    {
        /** @var User $user */
        $user         = $this->getUser();
        $notification = $this->notificationRepo->findOneBy(['id' => $notificationId, 'user' => $user]);

        if (!$notification) {
            return $this->response->error('Notification not found', 404, 'NOT_FOUND');
        }

        $notification->setIsRead(true);
        $notification->setReadAt(new \DateTime());
        $this->em->flush();

        $unreadCount = $this->notificationRepo->countUnread($user);

        return $this->response->success(['unreadCount' => $unreadCount], 'Notification marked as read');
    }

    // ─── POST /api/v1/notifications/read-all ─────────────────────────────────

    #[Route('/read-all', name: 'mark_all_read', methods: ['POST'])]
    public function markAllAsRead(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        // Bulk update — equivalent to Notification.update({ is_read: true }, { where: { user_id, is_read: false } })
        $markedCount = $this->notificationRepo->markAllRead($user);

        return $this->response->success([
            'markedCount' => $markedCount,
            'unreadCount' => 0,
        ], 'All notifications marked as read');
    }

    // ─── GET /api/v1/notifications/unread/count ───────────────────────────────

    #[Route('/unread/count', name: 'unread_count', methods: ['GET'])]
    public function getUnreadCount(): JsonResponse
    {
        /** @var User $user */
        $user  = $this->getUser();
        $count = $this->notificationRepo->countUnread($user);

        return $this->response->success(['count' => $count]);
    }

    // ─── DELETE /api/v1/notifications/:notificationId ────────────────────────

    #[Route('/{notificationId}', name: 'delete', methods: ['DELETE'])]
    public function deleteNotification(string $notificationId): JsonResponse
    {
        /** @var User $user */
        $user         = $this->getUser();
        $notification = $this->notificationRepo->findOneBy(['id' => $notificationId, 'user' => $user]);

        if (!$notification) {
            return $this->response->error('Notification not found', 404, 'NOT_FOUND');
        }

        $this->em->remove($notification);
        $this->em->flush();

        $unreadCount = $this->notificationRepo->countUnread($user);

        return $this->response->success(['unreadCount' => $unreadCount], 'Notification deleted successfully');
    }

    // ─── DELETE /api/v1/notifications/delete-all ─────────────────────────────

    #[Route('/delete-all', name: 'delete_all', methods: ['DELETE'])]
    public function deleteAllNotifications(): JsonResponse
    {
        /** @var User $user */
        $user         = $this->getUser();
        $deletedCount = $this->notificationRepo->deleteAllForUser($user);

        return $this->response->success(['deletedCount' => $deletedCount], 'All notifications deleted successfully');
    }

    // ─── Private helper ───────────────────────────────────────────────────────

    /**
     * Human-readable time diff label.
     * Equivalent to formatTimestamp() in notificationController.js.
     */
    private function formatTimestamp(\DateTimeInterface $date): string
    {
        $diffSeconds = (new \DateTime())->getTimestamp() - $date->getTimestamp();
        $mins  = (int) floor($diffSeconds / 60);
        $hours = (int) floor($mins / 60);

        if ($mins < 60)  return "{$mins}m ago";
        if ($hours < 24) return "{$hours}h ago";

        return $date->format('d M Y');
    }
}
