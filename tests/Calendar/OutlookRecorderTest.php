<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Calendar;

use App\Calendar\OutlookAccounts;
use App\Calendar\OutlookGraph;
use App\Calendar\OutlookRecorder;
use App\Entity\Activity;
use App\Entity\Project;
use App\Entity\User;
use App\Model\OutlookMeeting;
use App\Tests\Controller\AbstractControllerBaseTestCase;
use App\Tests\Mocks\OutlookHttpClient;
use PHPUnit\Framework\Attributes\Group;

#[Group('integration')]
final class OutlookRecorderTest extends AbstractControllerBaseTestCase
{
    public function testQuickRecordingRequiresAValidSeriesAssignmentAndAvailableTime(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        $this->request($client, '/calendar/');
        $user = $this->getUserByRole();
        $em = $this->getEntityManager();
        $accounts = new OutlookAccounts($em, new OutlookGraph(new OutlookHttpClient(), OutlookGraphTest::TENANT, 'client', 'secret'), 'test');
        $accounts->connect($user, 'code', 'verifier', 'https://localhost/cb');
        $conn = $accounts->connection($user);
        self::assertNotNull($conn);
        $recorder = self::getContainer()->get(OutlookRecorder::class);
        self::assertInstanceOf(OutlookRecorder::class, $recorder);
        self::assertTrue($recorder->canRecord());
        $this->setSystemConfiguration('timesheet.rounding.default.days', 'saturday,sunday');
        $this->setSystemConfiguration('timesheet.rounding.default.begin', 15);
        $this->setSystemConfiguration('timesheet.rounding.default.end', 15);
        $fixture = OutlookHttpClient::event('first');
        $fixture['start'] = ['dateTime' => '2026-10-24T09:07:00', 'timeZone' => 'UTC'];
        $fixture['end'] = ['dateTime' => '2026-10-24T09:43:00', 'timeZone' => 'UTC'];
        $first = OutlookMeeting::fromGraph($fixture);
        $second = OutlookMeeting::fromGraph(OutlookHttpClient::event('second'));
        self::assertNotNull($first);
        self::assertNotNull($second);
        $entry = $recorder->prepare($user, $conn, $first);
        $entry->setProject($em->find(Project::class, 1));
        $entry->setActivity($em->find(Activity::class, 1));
        self::assertFalse($recorder->save($user, $first, $entry, $recorder->version($conn, $first), true, false));
        self::assertTrue($recorder->save($user, $first, $entry, $recorder->version($conn, $first, $user), false, true));
        $em->refresh($entry);
        self::assertSame($first->begin->getTimestamp(), $entry->getBegin()?->getTimestamp());
        self::assertSame($first->end->getTimestamp(), $entry->getEnd()?->getTimestamp());
        self::assertNotNull($recorder->mapping($user, $conn, $second));
        $next = $recorder->prepare($user, $conn, $second);
        $version = $recorder->version($conn, $second);
        self::assertFalse($recorder->save($user, $second, $next, 'outdated', true, false));
        $timer = $recorder->prepare($user, $conn, $second);
        $timer->setEnd(null);
        $em->persist($timer);
        $em->flush();
        self::assertFalse($recorder->save($user, $second, $next, $version, true, false));
        $timer->setBegin(\DateTime::createFromImmutable($second->end));
        $em->persist($timer);
        $em->flush();
        self::assertTrue($recorder->save($user, $second, $next, $version, true, false));
        self::assertTrue($recorder->save($user, $second, $next, $version, true, false));
        self::assertSame($next, $recorder->recorded($user, $conn->key($second->occurrence)));
        self::assertCount(2, $recorder->recordedMeetings($user, $conn, [$first, $second]));
        self::assertNull($recorder->recorded($this->getUserByRole(User::ROLE_ADMIN), $conn->key($second->occurrence)));
        $future = OutlookHttpClient::event('future');
        $tomorrow = $second->end->modify('tomorrow');
        $future['start'] = ['dateTime' => $tomorrow->format('Y-m-d') . 'T09:00:00', 'timeZone' => 'UTC'];
        $future['end'] = ['dateTime' => $tomorrow->format('Y-m-d') . 'T09:30:00', 'timeZone' => 'UTC'];
        $meeting = OutlookMeeting::fromGraph($future);
        self::assertNotNull($meeting);
        // The running timer still overlaps the following day's occurrence.
        self::assertFalse($recorder->save($user, $meeting, $recorder->prepare($user, $conn, $meeting), $recorder->version($conn, $meeting), true, false));
        $activity = $em->find(Activity::class, 1);
        self::assertNotNull($activity);
        $activity->setVisible(false);
        self::assertNull($recorder->mapping($user, $conn, $second));
        $accounts->disconnect($user);
        self::assertSame($next, $recorder->recorded($user, $conn->key($second->occurrence)));
    }
}
