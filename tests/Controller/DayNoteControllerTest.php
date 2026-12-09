<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\DataFixtures\TimesheetFixtures;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;

#[Group('integration')]
final class DayNoteControllerTest extends AbstractControllerBaseTestCase
{
    public function testAdminAddsNoteToEmptyDayAndFindsItInBothViews(): void
    {
        $client = $this->getClientForAuthenticatedUser(User::ROLE_ADMIN);
        $id = $this->getUserByRole()->getId();
        $feed = '/day-notes/' . $id;
        $date = '2030-10-10';
        $query = ['user' => $id, 'date' => $date];
        $calendar = $this->request($client, '/calendar/', 'GET', $query);
        $widget = $calendar->filter('#day-notes');
        $token = $widget->attr('data-token');
        self::assertSame('/en' . $feed, $widget->attr('data-feed'));

        $edit = ['_token' => $token, 'date' => $date, 'text' => '<text> & "quotes"', 'revision' => ''];
        $this->request($client, $feed, 'POST', array_merge($edit, ['_token' => '']));
        self::assertResponseStatusCodeSame(403);
        $this->request($client, $feed, 'POST', array_merge($edit, ['date' => '2030-02-31']));
        self::assertResponseStatusCodeSame(400);
        $this->request($client, $feed, 'POST', $edit);
        self::assertResponseStatusCodeSame(204);
        $this->request($client, $feed, 'POST', $edit);
        self::assertResponseStatusCodeSame(409);

        $report = $this->request($client, '/reporting/user/week', 'GET', $query);
        self::assertSame('/en' . $feed, $report->filter('#day-notes')->attr('data-feed'));
        self::assertCount(1, $report->filter('[data-note-date="' . $date . '"]'));
        $this->request($client, $feed, 'GET', ['from' => $date, 'until' => $date]);
        self::assertResponseIsSuccessful();
        $content = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($content);
        self::assertArrayHasKey($date, $content);
        self::assertIsArray($content[$date]);
        self::assertSame($edit['text'], $content[$date]['text']);
    }

    public function testListUsesTheDisplayedDateAndShowsOneNoteForTwoEntries(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        $user = $this->getUserByRole();
        $user->setTimezone('Europe/Stockholm');
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
        $fixture = new TimesheetFixtures($user, 2);
        $fixture->setFixedStartDate(new \DateTime('2026-10-10 23:30:00', new \DateTimeZone('Europe/London')));
        $this->importFixture($fixture);
        $list = $this->request($client, '/timesheet/');
        self::assertCount(1, $list->filter('section.content #day-notes'));
        self::assertCount(1, $list->filter('[data-note-date="2026-10-11"]'));
        self::assertCount(0, $list->filter('[data-note-date="2026-10-10"]'));
    }

    public function testEmployeeAndAdminCanShareTheEmployeesNote(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        self::assertInstanceOf(KernelBrowser::class, $client);
        $employee = $this->getUserByRole();
        $admin = $this->getUserByRole(User::ROLE_ADMIN);
        $feed = '/day-notes/' . $employee->getId();
        $date = '2030-10-10';
        $calendar = $this->request($client, '/calendar/');
        self::assertCount(1, $calendar->filter('#day-notes textarea'));
        $edit = ['_token' => $calendar->filter('#day-notes')->attr('data-token'), 'date' => $date, 'text' => 'Employee reminder', 'revision' => ''];
        $this->request($client, $feed, 'POST', $edit);
        self::assertResponseStatusCodeSame(204);

        $client->loginUser($admin, 'secured_area');
        $report = $this->request($client, '/reporting/user/week', 'GET', ['user' => $employee->getId(), 'date' => $date]);
        $revision = $this->readRevision($client, $feed, $date, 'Employee reminder');
        $this->request($client, $feed, 'POST', [
            '_token' => $report->filter('#day-notes')->attr('data-token'), 'date' => $date, 'revision' => $revision, 'text' => 'Admin update',
        ]);
        self::assertResponseStatusCodeSame(204);

        $client->loginUser($employee, 'secured_area');
        $calendar = $this->request($client, '/calendar/');
        $edit['_token'] = $calendar->filter('#day-notes')->attr('data-token');
        $edit['revision'] = $this->readRevision($client, $feed, $date, 'Admin update');
        $edit['text'] = 'Employee update';
        $this->request($client, $feed, 'POST', $edit);
        self::assertResponseStatusCodeSame(204);
        $edit['revision'] = $this->readRevision($client, $feed, $date, 'Employee update');
        $edit['text'] = '';
        $this->request($client, $feed, 'POST', $edit);
        self::assertResponseStatusCodeSame(204);
        $period = ['from' => $date, 'until' => $date];
        $this->request($client, $feed, 'GET', $period);
        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{}', (string) $client->getResponse()->getContent());

        $other = '/day-notes/' . $admin->getId();
        $this->request($client, $other, 'GET', $period);
        self::assertResponseStatusCodeSame(403);
        $this->request($client, $other, 'POST', $edit);
        self::assertResponseStatusCodeSame(403);
    }

    private function readRevision(KernelBrowser $client, string $feed, string $date, string $expectedText): string
    {
        $this->request($client, $feed, 'GET', ['from' => $date, 'until' => $date]);
        self::assertResponseIsSuccessful();
        $notes = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($notes);
        self::assertIsArray($notes[$date]);
        self::assertSame($expectedText, $notes[$date]['text']);
        self::assertIsString($notes[$date]['revision']);

        return $notes[$date]['revision'];
    }

    public function testDesignatedFinancePermissionIsReadOnly(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        $this->grantPermissions(User::ROLE_USER, 'ROLE_DAY_NOTE_FINANCE', ['view_other_timesheet', 'view_other_reporting', 'view_all_data', 'view_all_day_notes']);
        $id = $this->getUserByRole(User::ROLE_ADMIN)->getId();
        $feed = '/day-notes/' . $id;
        $this->request($client, $feed, 'GET', ['from' => '2030-10-10', 'until' => '2030-10-16']);
        self::assertResponseIsSuccessful();
        $this->request($client, $feed, 'POST');
        self::assertResponseStatusCodeSame(403);
        $report = $this->request($client, '/reporting/user/week', 'GET', ['user' => $id]);
        self::assertSame('/en' . $feed, $report->filter('#day-notes')->attr('data-feed'));
        self::assertCount(1, $report->filter('#day-notes dialog [data-note-text]'));
        self::assertCount(0, $report->filter('#day-notes textarea, #day-notes [type=submit]'));
    }
}
