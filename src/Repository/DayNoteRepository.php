<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Repository;

use App\Entity\DayNote;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityRepository;

/**
 * @extends EntityRepository<DayNote>
 */
final class DayNoteRepository extends EntityRepository
{
    /**
     * @return array<string, array{text: string, revision: string}>
     */
    public function forPeriod(User $user, \DateTimeImmutable $from, \DateTimeImmutable $until): array
    {
        $results = $this->createQueryBuilder('n')
            ->select('n.date, n.text, n.revision')
            ->where('n.user = :user AND n.date BETWEEN :from AND :until')
            ->setParameter('user', $user)
            ->setParameter('from', $from, Types::DATE_IMMUTABLE)
            ->setParameter('until', $until, Types::DATE_IMMUTABLE)
            ->getQuery()->getResult();

        $notes = [];
        foreach ($results as $note) {
            $notes[$note['date']->format('Y-m-d')] = ['text' => $note['text'], 'revision' => $note['revision']];
        }

        return $notes;
    }

    /**
     * Apply the edit only to the revision displayed to the editor. Empty text removes it.
     */
    public function save(User $user, \DateTimeImmutable $date, string $text, string $revision): bool
    {
        $em = $this->getEntityManager();
        if ($revision === '') {
            if ($text === '') {
                return true;
            }

            try {
                $em->persist(new DayNote($user, $date, $text));
                $em->flush();
            } catch (UniqueConstraintViolationException) {
                return false;
            }

            return true;
        }

        $qb = $em->createQueryBuilder();
        if ($text === '') {
            $qb->delete(DayNote::class, 'n');
        } else {
            $qb->update(DayNote::class, 'n')
                ->set('n.text', ':text')->setParameter('text', $text)
                ->set('n.revision', ':next')->setParameter('next', bin2hex(random_bytes(16)));
        }

        return 1 === $qb->where('n.user = :user AND n.date = :date AND n.revision = :revision')
            ->setParameter('user', $user)
            ->setParameter('date', $date, Types::DATE_IMMUTABLE)
            ->setParameter('revision', $revision)
            ->getQuery()->execute();
    }
}
