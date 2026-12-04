<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Controller;

use App\Calendar\OutlookGraph;
use App\Entity\Activity;
use App\Entity\Customer;
use App\Entity\OutlookRecording;
use App\Entity\Project;
use App\Entity\Timesheet;
use App\Entity\TimesheetMeta;
use App\Event\TimesheetMetaDefinitionEvent;
use App\Tests\Calendar\OutlookGraphTest;
use App\Tests\Mocks\OutlookHttpClient;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\HttpClient\Response\MockResponse;

#[Group('integration')]
final class OutlookControllerTest extends AbstractControllerBaseTestCase
{
    public function testPersonalCalendarThroughConsentFormAndDisconnect(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        self::assertInstanceOf(\Symfony\Bundle\FrameworkBundle\KernelBrowser::class, $client);
        $client->disableReboot();
        $user = $this->getUserByRole();
        $user->setTimezone('Europe/Stockholm');
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
        self::getContainer()->set(OutlookGraph::class, new OutlookGraph(new OutlookHttpClient(), OutlookGraphTest::TENANT, 'client', 'secret'));
        $this->request($client, '/calendar/');
        $client->submit($client->getCrawler()->selectButton('Connect Outlook')->form());
        $location = $client->getResponse()->headers->get('Location');
        self::assertNotNull($location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $params);
        self::assertIsString($params['state']);
        $client->request('GET', '/auth/outlook/callback?code=fixture&state=' . $params['state']);
        self::assertTrue($client->getResponse()->isRedirect());
        $client->followRedirect();
        self::assertCount(1, $client->getCrawler()->filter('#outlook-visible'));
        self::assertCount(0, $client->getCrawler()->selectButton('Disconnect Outlook'));
        $this->request($client, '/outlook/events?start=2026-10-23&end=2026-10-26');
        $response = $client->getResponse();
        self::assertTrue($response->isSuccessful());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringNotContainsString('Sensitive subject', (string) $response->getContent());
        self::assertStringContainsString('Project meeting first', (string) $response->getContent());
        self::assertStringContainsString('2026-10-24T11:00:17+02:00', (string) $response->getContent());
        self::assertStringContainsString('2026-10-25T10:00:17+01:00', (string) $response->getContent());

        $this->request($client, '/timesheet/outlook?event=first');
        $form = $client->getCrawler()->filter('form[name=timesheet_edit_form]')->form();
        self::assertArrayHasKey('rememberSeries', $form->getPhpValues()['timesheet_edit_form']);
        $values = ['timesheet_edit_form[project]' => 1, 'timesheet_edit_form[activity]' => 1];
        $form->setValues($values);
        $staleAction = preg_replace('/version=[a-f0-9]+/', 'version=stale', $form->getUri());
        self::assertNotNull($staleAction);
        $client->request('POST', $staleAction, $form->getPhpValues(), server: ['HTTP_X_REQUESTED_WITH' => 'Kimai-Modal']);
        $client->followRedirect();
        self::assertCount(1, $client->getCrawler()->filter('#form_modal form'));
        self::assertCount(1, $client->getCrawler()->filter('#form_modal .invalid-feedback'));
        self::assertSame(0, $this->getEntityManager()->getRepository(OutlookRecording::class)->count([]));
        $client->submit($client->getCrawler()->filter('#form_modal form')->form(), $values);
        self::assertTrue($client->getResponse()->isRedirect());
        $recordings = $this->getEntityManager()->getRepository(OutlookRecording::class)->findAll();
        self::assertCount(1, $recordings);
        $saved = $recordings[0]->entry();
        $this->getEntityManager()->refresh($saved);
        self::assertSame(strtotime('2026-10-24T09:00:17Z'), $saved->getBegin()?->getTimestamp());
        self::assertSame(strtotime('2026-10-24T09:30:29Z'), $saved->getEnd()?->getTimestamp());
        $client->followRedirect();

        $em = $this->getEntityManager();
        $other = new Customer('Other customer');
        $other->setCountry('SE');
        $other->setCurrency('SEK');
        $other->setTimezone('Europe/Stockholm');
        $project = new Project();
        $project->setName('Other project');
        $project->setCustomer($other);
        $activity = new Activity();
        $activity->setName('Other activity');
        $activity->setProject($project);
        foreach ([$other, $project, $activity] as $entity) {
            $em->persist($entity);
        }
        $em->flush();

        $selector = 'form[name=timesheet_edit_form]';
        $this->request($client, '/timesheet/outlook?event=colleague');
        $form = $client->getCrawler()->filter($selector)->form();
        self::assertFalse($form->has('timesheet_edit_form[rememberSeries]'));
        self::assertSame('', $form->getPhpValues()['timesheet_edit_form']['customer']);
        self::assertSame('', $form->getPhpValues()['timesheet_edit_form']['project']);
        $this->request($client, '/timesheet/outlook?event=external');
        $form = $client->getCrawler()->filter($selector)->form();
        $submitted = $form->getPhpValues();
        self::assertSame((string) $saved->getProject()?->getCustomer()?->getId(), $submitted['timesheet_edit_form']['customer']);
        self::assertSame('', $submitted['timesheet_edit_form']['project']);
        self::assertSame('', $submitted['timesheet_edit_form']['activity']);
        $submitted['timesheet_edit_form']['customer'] = $other->getId();
        $submitted['timesheet_edit_form']['project'] = $project->getId();
        $submitted['timesheet_edit_form']['activity'] = $activity->getId();
        $client->request('POST', $form->getUri(), $submitted);
        self::assertTrue($client->getResponse()->isRedirect());
        self::assertSame(2, $em->getRepository(OutlookRecording::class)->count([]));
        $this->request($client, '/timesheet/outlook?event=another');
        $form = $client->getCrawler()->filter($selector)->form();
        self::assertSame('', $form->getPhpValues()['timesheet_edit_form']['customer']);
        self::assertSame('', $form->getPhpValues()['timesheet_edit_form']['project']);
        $this->request($client, '/timesheet/outlook?event=second');
        $form = $client->getCrawler()->filter($selector)->form();
        self::assertSame('1', $form->getPhpValues()['timesheet_edit_form']['project']);
        self::assertSame('1', $form->getPhpValues()['timesheet_edit_form']['activity']);
        $saved = $em->find(Timesheet::class, $saved->getId());
        self::assertNotNull($saved);
        self::assertSame(1, $saved->getProject()?->getId());
        self::assertSame(1, $saved->getActivity()?->getId());
        self::assertSame(strtotime('2026-10-24T09:00:17Z'), $saved->getBegin()?->getTimestamp());
        self::assertSame(strtotime('2026-10-24T09:30:29Z'), $saved->getEnd()?->getTimestamp());

        $preferences = '/profile/' . $user->getUserIdentifier() . '/prefs';
        $this->request($client, $preferences);
        $client->submit($client->getCrawler()->selectButton('Disconnect Outlook')->form());
        self::assertResponseRedirects('/en' . $preferences);
        $client->followRedirect();
        self::assertCount(0, $client->getCrawler()->selectButton('Disconnect Outlook'));
        $this->request($client, '/calendar/');
        self::assertCount(1, $client->getCrawler()->selectButton('Connect Outlook'));
        self::assertCount(0, $client->getCrawler()->filter('#outlook-visible'));
        $this->request($client, '/outlook/events?start=2026-10-23&end=2026-10-26');
        self::assertSame(503, $client->getResponse()->getStatusCode());
    }

    public function testSinglePostRecordsRememberedSeriesAndReturnsConflictsForReview(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        self::assertInstanceOf(\Symfony\Bundle\FrameworkBundle\KernelBrowser::class, $client);
        $client->disableReboot();
        $http = new OutlookHttpClient();
        self::getContainer()->set(OutlookGraph::class, new OutlookGraph($http, OutlookGraphTest::TENANT, 'client', 'secret'));
        $accounts = self::getContainer()->get(\App\Calendar\OutlookAccounts::class);
        self::assertInstanceOf(\App\Calendar\OutlookAccounts::class, $accounts);
        $accounts->connect($this->getUserByRole(), 'code', 'verifier', 'https://localhost/cb');

        $first = $this->request($client, '/timesheet/outlook?event=first');
        $client->submit($first->filter('form[name=timesheet_edit_form]')->form(), ['timesheet_edit_form[project]' => 1, 'timesheet_edit_form[activity]' => 1]);
        $page = $this->request($client, '/calendar/');
        $token = $page->filter('#outlook-visible')->attr('data-record-token');
        self::assertNotNull($token);
        $this->request($client, '/outlook/events?start=2026-10-23&end=2026-10-26');
        /** @var list<array{id: string, url: string, quickRecord: array{version: string}}> $feed */
        $feed = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $events = array_column($feed, null, 'id');
        $url = $events['second']['url'];
        $values = ['_token' => $token, 'outlook_quick' => $events['second']['quickRecord']['version']];
        $records = $this->getEntityManager()->getRepository(OutlookRecording::class);
        $reads = $http->getRequestsCount();
        $client->xmlHttpRequest('POST', $url, ['outlook_quick' => $values['outlook_quick']]);
        self::assertResponseStatusCodeSame(403);
        self::assertSame($reads, $http->getRequestsCount());
        $client->xmlHttpRequest('POST', $url, ['_token' => $token, 'outlook_quick' => 'stale']);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(1, $records->count([]));

        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $field = (new TimesheetMeta())->setName('location')->setType(ChoiceType::class)->setIsRequired(true)
            ->setOptions(['choices' => ['Office' => 'office', 'Home' => 'home'], 'expanded' => true]);
        $dispatcher->addListener(TimesheetMetaDefinitionEvent::class, static function (TimesheetMetaDefinitionEvent $event) use ($field): void {
            $event->getEntity()->setMetaField(clone $field);
        });
        $client->xmlHttpRequest('POST', $url, $values);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(1, $records->count([]));

        $field->setValue('office');
        $reads = $http->getRequestsCount();
        $client->xmlHttpRequest('POST', $url, $values);
        self::assertResponseStatusCodeSame(204);
        self::assertSame($reads + 1, $http->getRequestsCount());
        $client->xmlHttpRequest('POST', $url, $values);
        self::assertResponseStatusCodeSame(204);
        self::assertSame(2, $records->count([]));

        // The private occurrence overlaps the newly recorded one.
        $client->xmlHttpRequest('POST', $events['private']['url'], ['_token' => $token, 'outlook_quick' => $events['private']['quickRecord']['version']]);
        self::assertResponseStatusCodeSame(409);
        self::assertSame(2, $records->count([]));
        $modal = $client->request('GET', $events['private']['url'] . '&review=1', server: ['HTTP_X_REQUESTED_WITH' => 'Kimai-Modal']);
        self::assertCount(1, $modal->filter('#form_modal form .invalid-feedback'));
    }

    public function testMappedBookingRequiresFormBeforeStartAndRecordsFullIntervalFromStart(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        self::assertInstanceOf(\Symfony\Bundle\FrameworkBundle\KernelBrowser::class, $client);
        $client->disableReboot();
        $http = new OutlookHttpClient();
        self::getContainer()->set(OutlookGraph::class, new OutlookGraph($http, OutlookGraphTest::TENANT, 'client', 'secret'));
        $accounts = self::getContainer()->get(\App\Calendar\OutlookAccounts::class);
        self::assertInstanceOf(\App\Calendar\OutlookAccounts::class, $accounts);
        $accounts->connect($this->getUserByRole(), 'code', 'verifier', 'https://localhost/cb');

        $connection = $accounts->connection($this->getUserByRole());
        self::assertNotNull($connection);
        $connection->remember('series', 1, 1, 1);
        // Kimai shows the customer selector when there is a choice to make.
        $other = new Customer('Another customer');
        $other->setCountry('SE');
        $other->setCurrency('SEK');
        $other->setTimezone('Europe/Stockholm');
        $this->getEntityManager()->persist($other);
        $this->getEntityManager()->flush();
        $page = $this->request($client, '/calendar/');
        $token = $page->filter('#outlook-visible')->attr('data-record-token');
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach (['-15 minutes', '+1 day'] as $index => $offset) {
            $begin = $now->modify($offset);
            $end = $begin->modify('+30 minutes');
            $event = OutlookHttpClient::event('meeting-' . $index);
            $event['start'] = ['dateTime' => $begin->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'];
            $event['end'] = ['dateTime' => $end->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'];
            $http->setResponseFactory([
                new MockResponse(json_encode(['value' => [$event]], JSON_THROW_ON_ERROR)),
                new MockResponse(json_encode($event, JSON_THROW_ON_ERROR)),
            ]);
            $this->request($client, '/outlook/events?start=' . $begin->format('Y-m-d') . '&end=' . $end->modify('+1 day')->format('Y-m-d'));
            /** @var list<array{url: string, quickRecord: array{from: int, version: string}}> $rows */
            $rows = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
            self::assertSame($begin->getTimestamp(), $rows[0]['quickRecord']['from']);
            $client->xmlHttpRequest('POST', $rows[0]['url'], ['outlook_quick' => $rows[0]['quickRecord']['version'], '_token' => $token]);
            if ($offset === '+1 day') {
                self::assertResponseStatusCodeSame(409);
                self::assertSame(1, $this->getEntityManager()->getRepository(OutlookRecording::class)->count([]));
                $http->setResponseFactory(static fn () => new MockResponse(json_encode($event, JSON_THROW_ON_ERROR)));
                $client->request('GET', $rows[0]['url']);
                $form = $client->getCrawler()->filter('form[name=timesheet_edit_form]')->form();
                $values = $form->getPhpValues()['timesheet_edit_form'];
                self::assertSame('1', $values['customer']);
                self::assertSame('1', $values['project']);
                self::assertSame('1', $values['activity']);
                $client->submit($form);
                self::assertResponseRedirects();
            } else {
                self::assertResponseStatusCodeSame(204);
            }
            self::assertIsString($event['iCalUId']);
            $recording = $this->getEntityManager()->getRepository(OutlookRecording::class)->findOneBy(['occurrence' => $connection->key($event['iCalUId'])]);
            self::assertNotNull($recording);
            self::assertSame($begin->getTimestamp(), $recording->entry()->getBegin()?->getTimestamp());
            self::assertSame($end->getTimestamp(), $recording->entry()->getEnd()?->getTimestamp());
        }
        self::assertSame(2, $this->getEntityManager()->getRepository(OutlookRecording::class)->count([]));
    }

    public function testUserCanRecordWithoutRememberingSeries(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        self::assertInstanceOf(\Symfony\Bundle\FrameworkBundle\KernelBrowser::class, $client);
        $client->disableReboot();
        self::getContainer()->set(OutlookGraph::class, new OutlookGraph(new OutlookHttpClient(), OutlookGraphTest::TENANT, 'client', 'secret'));
        $accounts = self::getContainer()->get(\App\Calendar\OutlookAccounts::class);
        self::assertInstanceOf(\App\Calendar\OutlookAccounts::class, $accounts);
        $accounts->connect($this->getUserByRole(), 'code', 'verifier', 'https://localhost/cb');

        $this->request($client, '/timesheet/outlook?event=first');
        $form = $client->getCrawler()->filter('form[name=timesheet_edit_form]')->form();
        $client->submit($form, ['timesheet_edit_form[project]' => 1, 'timesheet_edit_form[activity]' => 1, 'timesheet_edit_form[rememberSeries]' => false]);
        self::assertSame(1, $this->getEntityManager()->getRepository(OutlookRecording::class)->count([]));

        $this->request($client, '/timesheet/outlook?event=second');
        $values = $client->getCrawler()->filter('form[name=timesheet_edit_form]')->form()->getPhpValues();
        self::assertSame('', $values['timesheet_edit_form']['project']);
        self::assertSame('', $values['timesheet_edit_form']['activity']);
    }

    public function testReconnectAfterExpiredGrantKeepsChoices(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        self::assertInstanceOf(\Symfony\Bundle\FrameworkBundle\KernelBrowser::class, $client);
        $client->disableReboot();
        $http = new OutlookHttpClient(expires: 1);
        self::getContainer()->set(OutlookGraph::class, new OutlookGraph($http, OutlookGraphTest::TENANT, 'client', 'secret'));
        $accounts = self::getContainer()->get(\App\Calendar\OutlookAccounts::class);
        self::assertInstanceOf(\App\Calendar\OutlookAccounts::class, $accounts);
        $user = $this->getUserByRole();
        $accounts->connect($user, 'code', 'verifier', 'https://localhost/cb');
        $connection = $accounts->connection($user);
        self::assertNotNull($connection);
        $connection->remember('series', 1, 1, 1);
        $connection->observeCustomer('customer.test', 1);
        $this->getEntityManager()->flush();
        $before = $connection->credentials();

        $http->setResponseFactory(new MockResponse('{"error":"invalid_grant"}', ['http_code' => 400]));
        $this->request($client, '/outlook/events?start=2026-10-23&end=2026-10-26');
        self::assertResponseStatusCodeSame(503);
        $errorForm = $this->request($client, '/calendar/')->filter('#outlook-unavailable')->selectButton('Reconnect Outlook')->form();
        $client->submit($errorForm);
        parse_str((string) parse_url((string) $client->getResponse()->headers->get('Location'), PHP_URL_QUERY), $params);
        self::assertIsString($params['state']);
        $client->request('GET', '/auth/outlook/callback?error=access_denied&state=' . $params['state']);
        self::assertResponseRedirects();
        $connection = $accounts->connection($user);
        self::assertNotNull($connection);
        self::assertSame($before, $connection->credentials());
        self::assertSame([1, 1, 1], $connection->assignment('series'));
        self::assertSame(1, $connection->domainCustomer('customer.test'));

        $preferences = $this->request($client, '/profile/' . $user->getUserIdentifier() . '/prefs');
        $client->submit($preferences->selectButton('Reconnect Outlook')->form());
        parse_str((string) parse_url((string) $client->getResponse()->headers->get('Location'), PHP_URL_QUERY), $params);
        self::assertIsString($params['state']);
        $http->setResponseFactory([
            new MockResponse('{"access_token":"renewed-access","refresh_token":"renewed-refresh","expires_in":3600}'),
            new MockResponse(json_encode(['id' => 'fixture-calendar', 'owner' => ['address' => $user->getEmail()]], JSON_THROW_ON_ERROR)),
        ]);
        $client->request('GET', '/auth/outlook/callback?code=renew&state=' . $params['state']);
        self::assertResponseRedirects();
        $connection = $accounts->connection($user);
        self::assertNotNull($connection);
        self::assertSame('renewed-access', $accounts->access($user)[1]);
        self::assertSame([1, 1, 1], $connection->assignment('series'));
        self::assertSame(1, $connection->domainCustomer('customer.test'));
    }

    public function testGraphThrottlingLeavesOrdinaryCalendarAvailable(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        self::assertInstanceOf(\Symfony\Bundle\FrameworkBundle\KernelBrowser::class, $client);
        $client->disableReboot();
        $http = new OutlookHttpClient();
        $graph = new OutlookGraph($http, OutlookGraphTest::TENANT, 'client', 'secret');
        self::getContainer()->set(OutlookGraph::class, $graph);
        $accounts = self::getContainer()->get(\App\Calendar\OutlookAccounts::class);
        self::assertInstanceOf(\App\Calendar\OutlookAccounts::class, $accounts);
        $accounts->connect($this->getUserByRole(), 'code', 'verifier', 'https://localhost/cb');
        $http->setResponseFactory(new \Symfony\Component\HttpClient\Response\MockResponse('', ['http_code' => 429]));
        $this->request($client, '/outlook/events?start=2026-10-23&end=2026-10-26');
        self::assertSame(503, $client->getResponse()->getStatusCode());
        $this->request($client, '/calendar/');
        self::assertCount(1, $client->getCrawler()->filter('#timesheet_calendar'));
        $this->request($client, '/timesheet/create');
        self::assertCount(1, $client->getCrawler()->filter('form[name=timesheet_edit_form]'));
    }

    public function testRefusesUnboundCallbackAndMissingCsrf(): void
    {
        $client = $this->getClientForAuthenticatedUser();
        $client->request('GET', '/auth/outlook/callback?code=fixture&state=unused');
        self::assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('POST', '/en/outlook/disconnect');
        self::assertSame(403, $client->getResponse()->getStatusCode());
        $client->request('POST', '/en/outlook/reconnect');
        self::assertResponseStatusCodeSame(403);
    }
}
