<?php

namespace App\Controller;

use App\Entity\Appointment;
use App\Entity\Consultation;
use App\Entity\Message;
use App\Entity\User;
use App\Service\ApiResponseService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * ConsultationController — Symfony equivalent of controllers/consultationController.js.
 */
#[Route('/consultations', name: 'consultation_')]
class ConsultationController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ApiResponseService     $response,
    ) {}

    private function formatConsultation(Consultation $c, bool $withMessages = false): array
    {
        $data = [
            'id'             => $c->getId(),
            'appointment_id' => $c->getAppointment()?->getId(),
            'doctor_id'      => $c->getDoctor()->getId(),
            'patient_id'     => $c->getPatient()->getId(),
            'status'         => $c->getStatus(),
            'meeting_url'    => $c->getMeetingUrl(),
            'start_time'     => $c->getStartTime()?->format(\DateTime::ATOM),
            'end_time'       => $c->getEndTime()?->format(\DateTime::ATOM),
            'symptoms'       => $c->getSymptoms(),
            'controls'       => $c->getControls(),
            'appointment'    => $c->getAppointment() ? [
                'id'     => $c->getAppointment()->getId(),
                'date'   => $c->getAppointment()->getDate()->format('Y-m-d'),
                'time'   => $c->getAppointment()->getTimeString(),
                'type'   => $c->getAppointment()->getType(),
                'status' => $c->getAppointment()->getStatus(),
            ] : null,
            'created_at' => $c->getCreatedAt()->format(\DateTime::ATOM),
            'updated_at' => $c->getUpdatedAt()->format(\DateTime::ATOM),
        ];

        if ($withMessages) {
            $messages = $this->em->getRepository(Message::class)
                ->createQueryBuilder('m')
                ->where('m.consultationId = :cid')
                ->andWhere('m.senderId = :uid OR m.receiverId = :uid')
                ->setParameter('cid', $c->getId())
                ->setParameter('uid', $c->getPatient()->getId())
                ->orderBy('m.createdAt', 'ASC')
                ->getQuery()
                ->getResult();

            $data['messages'] = array_map(fn(Message $m) => [
                'id'          => $m->getId(),
                'sender_id'   => $m->getSenderId(),
                'receiver_id' => $m->getReceiverId(),
                'content'     => $m->getContent(),
                'type'        => $m->getMessageType(),
                'is_read'     => $m->isRead(),
                'sent_at'     => $m->getCreatedAt()->format(\DateTime::ATOM),
            ], $messages);
        }

        return $data;
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function getConsultations(Request $request): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $status = $request->query->get('status');
        $limit  = (int) $request->query->get('limit', 10);
        $offset = (int) $request->query->get('offset', 0);

        $qb = $this->em->getRepository(Consultation::class)
            ->createQueryBuilder('c')
            ->where('c.patient = :patient')
            ->setParameter('patient', $user)
            ->orderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        if ($status) $qb->andWhere('c.status = :status')->setParameter('status', $status);

        $consultations = $qb->getQuery()->getResult();
        $total         = (clone $qb)->select('COUNT(c.id)')->setMaxResults(null)->setFirstResult(0)->getQuery()->getSingleScalarResult();

        return $this->response->success([
            'consultations' => array_map(fn($c) => $this->formatConsultation($c), $consultations),
            'pagination'    => ['total' => (int) $total, 'limit' => $limit, 'offset' => $offset, 'totalPages' => (int) ceil($total / $limit)],
        ]);
    }

    #[Route('/upcoming', name: 'upcoming', methods: ['GET'])]
    public function getUpcoming(): JsonResponse
    {
        /** @var User $user */
        $user = $this->getUser();

        $consultations = $this->em->getRepository(Consultation::class)
            ->createQueryBuilder('c')
            ->where('c.patient = :patient')
            ->andWhere('c.status = :status')
            ->andWhere('c.startTime >= :now')
            ->setParameter('patient', $user)
            ->setParameter('status', 'active')
            ->setParameter('now', new \DateTime())
            ->orderBy('c.startTime', 'ASC')
            ->setMaxResults(5)
            ->getQuery()
            ->getResult();

        return $this->response->success([
            'upcoming' => array_map(fn($c) => $this->formatConsultation($c), $consultations),
            'count'    => count($consultations),
        ]);
    }

    #[Route('/history', name: 'history', methods: ['GET'])]
    public function getHistory(Request $request): JsonResponse
    {
        /** @var User $user */
        $user   = $this->getUser();
        $limit  = (int) $request->query->get('limit', 10);
        $offset = (int) $request->query->get('offset', 0);

        $qb = $this->em->getRepository(Consultation::class)
            ->createQueryBuilder('c')
            ->where('c.patient = :patient')
            ->andWhere('c.status IN (:statuses)')
            ->setParameter('patient', $user)
            ->setParameter('statuses', ['completed', 'abandoned'])
            ->orderBy('c.endTime', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        $consultations = $qb->getQuery()->getResult();
        $total         = (clone $qb)->select('COUNT(c.id)')->setMaxResults(null)->setFirstResult(0)->getQuery()->getSingleScalarResult();

        return $this->response->success([
            'history'    => array_map(fn($c) => $this->formatConsultation($c), $consultations),
            'pagination' => ['total' => (int) $total, 'limit' => $limit, 'offset' => $offset],
        ]);
    }

    #[Route('/{consultationId}', name: 'by_id', methods: ['GET'])]
    public function getById(string $consultationId): JsonResponse
    {
        /** @var User $user */
        $user         = $this->getUser();
        $consultation = $this->em->getRepository(Consultation::class)
            ->findOneBy(['id' => $consultationId, 'patient' => $user]);

        if (!$consultation) {
            return $this->response->error('Consultation not found', 404, 'NOT_FOUND');
        }

        return $this->response->success(['consultation' => $this->formatConsultation($consultation, true)]);
    }

    #[Route('/{appointmentId}/start', name: 'start', methods: ['POST'])]
    public function startConsultation(string $appointmentId): JsonResponse
    {
        /** @var User $user */
        $user        = $this->getUser();
        $appointment = $this->em->getRepository(Appointment::class)
            ->findOneBy(['id' => $appointmentId, 'patient' => $user]);

        if (!$appointment) return $this->response->error('Appointment not found', 404, 'NOT_FOUND');
        if ($appointment->getStatus() !== 'confirmed') {
            return $this->response->error('Appointment is not confirmed yet', 400, 'APPOINTMENT_NOT_CONFIRMED');
        }

        $consultation = $this->em->getRepository(Consultation::class)
            ->findOneBy(['appointment' => $appointment]);

        if (!$consultation || !$consultation->getMeetingUrl()) {
            return $this->response->error('The doctor has not started the consultation yet. Please wait.', 404, 'CONSULTATION_NOT_STARTED');
        }

        return $this->response->success([
            'consultationId' => $consultation->getId(),
            'status'         => $consultation->getStatus(),
            'meetingUrl'     => $consultation->getMeetingUrl(),
            'startTime'      => $consultation->getStartTime()?->format(\DateTime::ATOM),
        ]);
    }
}
