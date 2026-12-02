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
use App\Tests\Calendar\OutlookGraphTest;
use App\Tests\Mocks\OutlookHttpClient;
use PHPUnit\Framework\Attributes\Group;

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
        $values = ['timesheet_edit_form[project]' => 1, 'timesheet_edit_form[activity]' => 1, 'timesheet_edit_form[rememberSeries]' => true];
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
    }
}
