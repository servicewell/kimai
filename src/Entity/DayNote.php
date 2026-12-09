<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity;

use App\Repository\DayNoteRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DayNoteRepository::class)]
#[ORM\Table(name: 'kimai2_day_notes')]
#[ORM\UniqueConstraint(name: 'uniq_day_note_user_date', columns: ['user_id', 'note_date'])]
class DayNote
{
    public const MAX_LENGTH = 400;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(length: 32)]
    private string $revision;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(name: 'note_date', type: Types::DATE_IMMUTABLE)]
        private \DateTimeImmutable $date,
        #[ORM\Column(length: self::MAX_LENGTH)]
        private string $text
    ) {
        $this->revision = bin2hex(random_bytes(16));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getText(): string
    {
        return $this->text;
    }

    public function getRevision(): string
    {
        return $this->revision;
    }

    public function getUser(): User
    {
        return $this->user;
    }
}
