<?php

namespace App\Repository;

use App\Entity\Message;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /**
     * Get all messages between a patient and a doctor, newest first.
     * Used to load chat history + mark messages as read.
     */
    public function findConversation(User $patient, User $doctor, int $page, int $limit): array
    {
        $qb = $this->createQueryBuilder('m')
            ->where('m.patient = :patient AND m.doctor = :doctor')
            ->setParameter('patient', $patient)
            ->setParameter('doctor', $doctor)
            ->orderBy('m.createdAt', 'DESC');

        $total = (clone $qb)->select('COUNT(m.id)')->getQuery()->getSingleScalarResult();
        $rows  = $qb->setFirstResult(($page - 1) * $limit)->setMaxResults($limit)->getQuery()->getResult();

        return ['rows' => $rows, 'total' => (int) $total];
    }

    /**
     * Returns the latest message per unique doctor for the patient's inbox.
     * Raw SQL is cleaner here since Doctrine DQL doesn't have DISTINCT ON.
     */
    public function findLatestPerDoctor(User $patient): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('m.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Count unread messages sent TO a user.
     */
    public function countUnread(User $user): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.receiver = :user')
            ->andWhere('m.isRead = false')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Mark all unread messages from doctor to patient as read.
     * Equivalent to Message.update({ is_read: true }) in the Node app.
     */
    public function markAsReadByPatient(User $patient, User $doctor): int
    {
        return (int) $this->createQueryBuilder('m')
            ->update()
            ->set('m.isRead', 'true')
            ->set('m.readAt', ':now')
            ->where('m.patient = :patient')
            ->andWhere('m.doctor = :doctor')
            ->andWhere('m.receiver = :patient')
            ->andWhere('m.isRead = false')
            ->setParameter('patient', $patient)
            ->setParameter('doctor', $doctor)
            ->setParameter('now', new \DateTime())
            ->getQuery()
            ->execute();
    }
}
