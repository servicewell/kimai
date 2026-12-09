<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Repository;

use App\Repository\DayNoteRepository;
use App\Tests\KernelTestTrait;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

#[Group('integration')]
final class DayNoteRepositoryTest extends KernelTestCase
{
    use KernelTestTrait;

    public function testConcurrentEditsAndDateRange(): void
    {
        $notes = self::getContainer()->get(DayNoteRepository::class);
        self::assertInstanceOf(DayNoteRepository::class, $notes);
        $user = $this->getUserByRole();
        $date = new \DateTimeImmutable('2026-10-10');
        self::assertTrue($notes->save($user, $date, 'Weekend', ''));
        $read = $notes->forPeriod($user, $date, $date)['2026-10-10'];
        self::assertSame('Weekend', $read['text']);
        self::assertSame([], $notes->forPeriod($user, $date->modify('+1 day'), $date->modify('+1 month')));
        self::assertTrue($notes->save($user, $date, 'Updated', $read['revision']));
        self::assertFalse($notes->save($user, $date, '', $read['revision']));
        $latest = $notes->forPeriod($user, $date, $date)['2026-10-10'];
        self::assertSame('Updated', $latest['text']);
        self::assertTrue($notes->save($user, $date, '', $latest['revision']));
        self::assertSame([], $notes->forPeriod($user, $date, $date));
    }
}
