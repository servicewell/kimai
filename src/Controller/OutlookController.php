<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Controller;

use App\Calendar\OutlookAccounts;
use App\Calendar\OutlookGraph;
use App\Calendar\OutlookMailboxException;
use App\Calendar\OutlookRecorder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route(path: '/outlook')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class OutlookController extends AbstractController
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    /** Start a PKCE challenge bound to the current Kimai session and user. */
    #[Route(path: '/connect', name: 'outlook_connect', methods: ['POST'])]
    #[Route(path: '/reconnect', name: 'outlook_reconnect', defaults: ['reconnect' => true], methods: ['POST'])]
    public function connect(Request $request, OutlookGraph $graph, RateLimiterFactory $outlookConnectLimiter, bool $reconnect = false): Response
    {
        $this->checkAction($request);
        if (!$graph->enabled()) {
            throw $this->createNotFoundException();
        }
        if (!$outlookConnectLimiter->create((string) $this->getUser()->getId())->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException();
        }
        $state = bin2hex(random_bytes(32));
        $verifier = bin2hex(random_bytes(32));
        $callback = $this->generateUrl('outlook_callback', [], UrlGeneratorInterface::ABSOLUTE_URL);
        $request->getSession()->set('outlook.challenge', [$state, $verifier, $this->getUser()->getId(), time(), $callback, $reconnect]);

        return $this->redirect($graph->authorize($callback, $state, $verifier, $this->getUser()->getEmail() ?? ''));
    }

    /** Consume the challenge even on refusal. The callback has a fixed, locale-independent URL. */
    public function callback(Request $request, OutlookAccounts $accounts): Response
    {
        $challenge = $request->getSession()->remove('outlook.challenge');
        if (!\is_array($challenge) || !\in_array(\count($challenge), [5, 6], true) || !\is_string($challenge[0]) || !\is_string($challenge[1])
            || !\is_int($challenge[3]) || !\is_string($challenge[4]) || $challenge[2] !== $this->getUser()->getId()
            || $challenge[3] < time() - 600 || !hash_equals($challenge[0], $request->query->getString('state'))) {
            throw $this->createAccessDeniedException('Expired Outlook request');
        }
        $code = $request->query->getString('code');
        if ($code === '') {
            $this->addFlash('warning', $request->query->getString('error') === 'access_denied' ? 'outlook.consent_denied' : 'outlook.connect_failed');
        } else {
            try {
                $reconnect = ($challenge[5] ?? false) === true;
                $accounts->connect($this->getUser(), $code, $challenge[1], $challenge[4], $reconnect);
                if ($reconnect) {
                    $this->addFlash('success', 'outlook.reconnected');
                }
            } catch (OutlookMailboxException $error) {
                $this->addFlash('warning', $error->getMessage());
            } catch (\Exception) {
                $this->addFlash('warning', 'outlook.connect_failed');
            }
        }

        return $this->redirectToRoute('calendar', ['_locale' => $this->getUser()->getLanguage()]);
    }

    #[Route(path: '/disconnect', name: 'outlook_disconnect', methods: ['POST'])]
    public function disconnect(Request $request, OutlookAccounts $accounts): Response
    {
        $this->checkAction($request);
        $request->getSession()->remove('outlook.challenge');
        $accounts->disconnect($this->getUser());

        return $this->redirectToRoute('user_profile_preferences', ['username' => $this->getUser()->getUserIdentifier()]);
    }

    private function checkAction(Request $request): void
    {
        if (!$this->isCsrfTokenValid('outlook_account', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
    }

    /** Return a private FullCalendar feed, always scoped to the requester. */
    #[Route(path: '/events', name: 'outlook_events', methods: ['GET'])]
    public function events(Request $request, OutlookGraph $graph, OutlookAccounts $accounts, OutlookRecorder $recorder): JsonResponse
    {
        $result = [];
        $user = $this->getUser();
        try {
            $from = $request->query->getString('start');
            $to = $request->query->getString('end');
            $zone = $user->getDateTimezone();
            $begin = \DateTimeImmutable::createFromFormat('!Y-m-d', $from, $zone);
            $end = \DateTimeImmutable::createFromFormat('!Y-m-d', $to, $zone);
            if ($begin === false || $end === false || $begin->format('Y-m-d') !== $from || $end->format('Y-m-d') !== $to || $end <= $begin || $end > $begin->modify('+63 days')) {
                return new JsonResponse([], Response::HTTP_BAD_REQUEST, ['Cache-Control' => 'private, no-store']);
            }
            [$connection, $access] = $accounts->access($user);
            $meetings = $graph->meetings($access, $begin, $end);
            $recordings = $recorder->recordedMeetings($user, $connection, $meetings);
            $canCreate = $this->isGranted('create_own_timesheet') && $recorder->canRecord();
            foreach ($meetings as $meeting) {
                $subject = $meeting->subject ?? $this->translator->trans('outlook.busy');
                $title = 'Outlook · ' . $subject;
                $url = null;
                $quickRecord = null;
                $recorded = $recordings[$connection->key($meeting->occurrence)] ?? null;
                if ($recorded !== null) {
                    $title .= ' · ' . $this->translator->trans('outlook.recorded');
                    if ($this->isGranted('edit', $recorded)) {
                        $url = $this->generateUrl('timesheet_edit', ['id' => $recorded->getId()]);
                    }
                } elseif ($canCreate) {
                    $url = $this->generateUrl('outlook_entry', ['event' => $meeting->id]);
                    $assignment = $recorder->mapping($user, $connection, $meeting);
                    if ($assignment !== null) {
                        [$project, $activity] = $assignment;
                        $title .= ' · ' . $project->getCustomer()?->getName() . ' / ' . $project->getName() . ' / ' . $activity->getName();
                        $quickRecord = ['from' => $meeting->begin->getTimestamp(), 'version' => $recorder->version($connection, $meeting)];
                    }
                }
                $result[] = ['id' => $meeting->id, 'start' => $meeting->begin->setTimezone($zone)->format(DATE_ATOM), 'end' => $meeting->end->setTimezone($zone)->format(DATE_ATOM),
                    'title' => $title, 'subject' => $subject, 'recorded' => $recorded !== null, 'url' => $url, 'quickRecord' => $quickRecord];
            }
            $response = new JsonResponse($result);
        } catch (\Exception) {
            $response = new JsonResponse([], Response::HTTP_SERVICE_UNAVAILABLE);
        }
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
