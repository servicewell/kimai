<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'kimai2_outlook_recording')]
class OutlookRecording
{
    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Id]
        #[ORM\Column(length: 64)]
        private string $occurrence,
        #[ORM\OneToOne(targetEntity: Timesheet::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Timesheet $entry,
    ) {
    }

    public function entry(): Timesheet
    {
        return $this->entry;
    }

    public function key(): string
    {
        return $this->occurrence;
    }
}
