<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Model;

use App\Model\OutlookMeeting;
use App\Tests\Mocks\OutlookHttpClient;
use PHPUnit\Framework\TestCase;

final class OutlookMeetingTest extends TestCase
{
    public function testIntervalAndPrivacy(): void
    {
        $row = OutlookHttpClient::event('first');
        $zone = new \DateTimeZone('Europe/Stockholm');
        $meeting = OutlookMeeting::fromGraph($row);
        self::assertNotNull($meeting);
        self::assertSame('customer.test', $meeting->externalOrganizerDomain('me@example.com'));
        self::assertNull($meeting->externalOrganizerDomain('me@Customer.Test'));
        self::assertNull($meeting->externalOrganizerDomain('me@sub.customer.test'));
        self::assertNull($meeting->externalOrganizerDomain(null));
        foreach ([['isOrganizer' => true], ['isOrganizer' => null], ['organizer' => []], ['organizer' => ['emailAddress' => ['address' => 'invalid']]]] as $override) {
            self::assertNull(OutlookMeeting::fromGraph($override + $row)?->externalOrganizerDomain('me@example.com'));
        }
        $incomplete = $row;
        unset($incomplete['isOrganizer']);
        self::assertNull(OutlookMeeting::fromGraph($incomplete)?->externalOrganizerDomain('me@example.com'));
        self::assertSame('11:00', OutlookMeeting::fromGraph($row)?->begin->setTimezone($zone)->format('H:i'));
        self::assertSame('10:00', OutlookMeeting::fromGraph(OutlookHttpClient::event('second'))?->begin->setTimezone($zone)->format('H:i'));
        foreach (['private', 'confidential', 'personal'] as $sensitivity) {
            self::assertNull(OutlookMeeting::fromGraph(['sensitivity' => $sensitivity] + $row)?->subject);
            self::assertNull(OutlookMeeting::fromGraph(['sensitivity' => $sensitivity] + $row)?->externalOrganizerDomain('me@example.com'));
        }
        foreach ([['isAllDay' => true], ['isCancelled' => true], ['responseStatus' => ['response' => 'declined']], ['start' => $row['end']]] as $override) {
            self::assertNull(OutlookMeeting::fromGraph($override + $row));
        }
    }
}
