<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Entity;

use App\Entity\DayNote;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class DayNoteTest extends TestCase
{
    public function testStoresEmployeeDateAndPlainText(): void
    {
        $user = new User();
        $date = new \DateTimeImmutable('2026-10-05');
        $note = new DayNote($user, $date, 'Worked Saturday');
        self::assertNull($note->getId());
        self::assertSame($user, $note->getUser());
        self::assertSame($date, $note->getDate());
        self::assertSame('Worked Saturday', $note->getText());
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $note->getRevision());
    }
}
