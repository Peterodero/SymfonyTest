<?php

namespace App\Controller;

use App\Entity\Appointment;
use App\Entity\Message;
use App\Entity\User;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * ChatController — Symfony equivalent of controllers/chatController.js.
 *
 * SYMFONY CONCEPT — No Socket.io:
 * The Node app used Socket.io for real-time push (getIO().to(doctorId).emit(...)).
 * In Symfony, real-time would use Mercure (built into Symfony) or a separate
 * WebSocket server. For now the REST endpoints work identically — real-time
 * push is a TODO that would use Symfony's MercureBundle.
 */
#[Route('/chat', name: 'chat_')]
class ChatController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ApiResponseService     $response,
    ) {}

    // ─── GET /api/v1/chat/conversations ──────────────────────────────────────

    #[Route('/conversations', name: 'conversations', methods: ['GET'])]
    public function getConversations(): JsonResponse
    {
        /** @var User $user */
        $patientId = $this->getUser()->getId();

        // All messages for this patient, newest first
        $messages = $this->em->getRepository(Message::class)
            ->createQueryBuilder('m')
            ->where('m.patientId = :pid')
            ->setParameter('pid', $patientId)
            ->orderBy('m.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        // Group by doctor — keep only the latest per doctor
        $conversationMap = [];
        foreach ($messages as $msg) {
            if (!isset($conversationMap[$msg->getDoctorId()])) {
                $conversationMap[$msg->getDoctorId()] = $msg;
            }
        }

        // Unread counts per doctor
        $unreadMessages = $this->em->getRepository(Message::class)
            ->createQueryBuilder('m')
            ->where('m.patientId = :pid')
            ->andWhere('m.receiverId = :pid')
            ->andWhere('m.isRead = false')
            ->setParameter('pid', $patientId)
            ->getQuery()
            ->getResult();

        $unreadMap = [];
        foreach ($unreadMessages as $m) {
            $unreadMap[$m->getDoctorId()] = ($unreadMap[$m->getDoctorId()] ?? 0) + 1;
        }

        // Fetch doctor profiles
        $doctorIds = array_keys($conversationMap);
        $doctors   = $doctorIds ? $this->em->getRepository(User::class)
            ->createQueryBuilder('u')
            ->where('u.id IN (:ids)')
            ->setParameter('ids', $doctorIds)
            ->getQuery()
            ->getResult() : [];

        $doctorMap = [];
        foreach ($doctors as $d) $doctorMap[$d->getId()] = $d;

        $conversations = array_map(function (string $doctorId) use ($conversationMap, $doctorMap, $unreadMap, $patientId) {
            $lastMsg = $conversationMap[$doctorId];
            $doctor  = $doctorMap[$doctorId] ?? null;
            return [
                'doctorId'          => $doctorId,
                'doctorName'        => $doctor?->getFullName() ?? 'Unknown',
                'doctorSpecialty'   => $doctor?->getSpecialty(),
                'doctorProfileImage'=> $doctor?->getProfileImageUrl(),
                'lastMessage' => [
                    'id'       => $lastMsg->getId(),
                    'content'  => $lastMsg->getMessageType() === 'text' ? $lastMsg->getContent() : "📎 {$lastMsg->getMessageType()}",
                    'sentAt'   => $lastMsg->getCreatedAt()->format(\DateTime::ATOM),
                    'sentByMe' => $lastMsg->getSenderId() === $patientId,
                ],
                'unreadCount' => $unreadMap[$doctorId] ?? 0,
            ];
        }, $doctorIds);

        // Sort by latest message
        usort($conversations, fn($a, $b) => strcmp($b['lastMessage']['sentAt'], $a['lastMessage']['sentAt']));

        return $this->response->success(['conversations' => $conversations]);
    }

    // ─── GET /api/v1/chat/:doctorId/messages ─────────────────────────────────

    #[Route('/{doctorId}/messages', name: 'messages', methods: ['GET'])]
    public function getMessages(string $doctorId, Request $request): JsonResponse
    {
        /** @var User $patient */
        $patient   = $this->getUser();
        $page      = (int) $request->query->get('page', 1);
        $limit     = (int) $request->query->get('limit', 30);

        $doctor = $this->em->getRepository(User::class)->findOneBy(['id' => $doctorId, 'role' => 'doctor']);
        if (!$doctor) return $this->response->error('Doctor not found', 404, 'NOT_FOUND');

        $qb = $this->em->getRepository(Message::class)
            ->createQueryBuilder('m')
            ->where('m.patientId = :pid')
            ->andWhere('m.doctorId = :did')
            ->setParameter('pid', $patient->getId())
            ->setParameter('did', $doctorId)
            ->orderBy('m.createdAt', 'DESC');

        $total    = (clone $qb)->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();
        $messages = $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();

        // Mark doctor's messages as read
        $this->em->createQuery(
            'UPDATE App\Entity\Message m SET m.isRead = true, m.readAt = :now
             WHERE m.patientId = :pid AND m.doctorId = :did AND m.receiverId = :pid AND m.isRead = false'
        )->setParameters(['now' => new \DateTime(), 'pid' => $patient->getId(), 'did' => $doctorId])->execute();

        return $this->response->success([
            'doctor' => [
                'id'           => $doctor->getId(),
                'name'         => $doctor->getFullName(),
                'specialty'    => $doctor->getSpecialty(),
                'profileImage' => $doctor->getProfileImageUrl(),
            ],
            'messages'   => array_map(fn(Message $m) => [
                'id'          => $m->getId(),
                'content'     => $m->getContent(),
                'messageType' => $m->getMessageType(),
                'fileUrl'     => $m->getFileUrl(),
                'sentByMe'    => $m->getSenderId() === $patient->getId(),
                'isRead'      => $m->isRead(),
                'readAt'      => $m->getReadAt()?->format(\DateTime::ATOM),
                'sentAt'      => $m->getCreatedAt()->format(\DateTime::ATOM),
            ], $messages),
            'pagination' => ['total' => (int) $total, 'page' => $page, 'limit' => $limit, 'totalPages' => (int) ceil($total / $limit)],
        ]);
    }

    // ─── POST /api/v1/chat/:doctorId/send ────────────────────────────────────

    #[Route('/{doctorId}/send', name: 'send', methods: ['POST'])]
    public function sendMessage(string $doctorId, Request $request): JsonResponse
    {
        /** @var User $patient */
        $patient = $this->getUser();
        $data    = $request->toArray();

        $doctor = $this->em->getRepository(User::class)->findOneBy(['id' => $doctorId, 'role' => 'doctor']);
        if (!$doctor) return $this->response->error('Doctor not found', 404, 'DOCTOR_NOT_FOUND');

        // Verify relationship — must have a non-cancelled appointment
        $hasAppt = $this->em->getRepository(Appointment::class)
            ->createQueryBuilder('a')
            ->where('a.patient = :patient')
            ->andWhere('a.doctor = :doctor')
            ->andWhere('a.status != :cancelled')
            ->setParameter('patient', $patient)
            ->setParameter('doctor', $doctor)
            ->setParameter('cancelled', 'cancelled')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        if (!$hasAppt) {
            return $this->response->error('You can only message doctors you have an appointment with.', 403, 'NO_RELATIONSHIP');
        }

        $content = $data['content'] ?? null;
        $fileUrl = $data['fileUrl'] ?? null;

        if (!$content && !$fileUrl) {
            return $this->response->error('Message content is required', 400, 'MISSING_CONTENT');
        }

        $message = new Message();
        $message->setSenderId($patient->getId());
        $message->setReceiverId($doctorId);
        $message->setPatientId($patient->getId());
        $message->setDoctorId($doctorId);
        $message->setContent($content ?? '');
        $message->setMessageType($data['messageType'] ?? 'text');
        $message->setFileUrl($fileUrl);
        $message->setIsRead(false);

        $this->em->persist($message);
        $this->em->flush();

        // TODO: Push real-time via Mercure: $hub->publish(new Update("doctor/{$doctorId}", json_encode($payload)));

        return $this->response->success([
            'id'          => $message->getId(),
            'senderId'    => $patient->getId(),
            'senderName'  => $patient->getFullName(),
            'content'     => $message->getContent(),
            'messageType' => $message->getMessageType(),
            'fileUrl'     => $message->getFileUrl(),
            'isRead'      => false,
            'sentAt'      => $message->getCreatedAt()->format(\DateTime::ATOM),
        ], 'Message sent', 201);
    }

    // ─── PATCH /api/v1/chat/:doctorId/read ───────────────────────────────────

    #[Route('/{doctorId}/read', name: 'mark_read', methods: ['PATCH'])]
    public function markAsRead(string $doctorId): JsonResponse
    {
        /** @var User $patient */
        $patient = $this->getUser();

        $updated = $this->em->createQuery(
            'UPDATE App\Entity\Message m SET m.isRead = true, m.readAt = :now
             WHERE m.patientId = :pid AND m.doctorId = :did AND m.receiverId = :pid AND m.isRead = false'
        )->setParameters(['now' => new \DateTime(), 'pid' => $patient->getId(), 'did' => $doctorId])->execute();

        return $this->response->success(['updated' => $updated], 'Messages marked as read');
    }
}
