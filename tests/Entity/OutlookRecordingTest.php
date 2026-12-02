<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Entity;

use App\Entity\OutlookRecording;
use App\Entity\Timesheet;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class OutlookRecordingTest extends TestCase
{
    public function testLinkedEntry(): void
    {
        $entry = new Timesheet();
        $recording = new OutlookRecording(new User(), 'event', $entry);
        self::assertSame($entry, $recording->entry());
        self::assertSame('event', $recording->key());
    }
}
