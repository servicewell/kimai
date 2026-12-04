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
use App\Calendar\OutlookRecorder;
use App\Entity\Timesheet;
use App\Event\TimesheetMetaDisplayEvent;
use App\Export\ServiceExport;
use App\Form\TimesheetEditForm;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * No permission check on controller level, only for single routes.
 *
 * There was "view_own_timesheet" here once, but it is a bug, as some companies (rarely, but existing) want their
 * employees to enter time, but not to see it afterward.
 *
 * It is legit to only own "create_own_timesheet" without "view_own_timesheet".
 */
#[Route(path: '/timesheet')]
final class TimesheetController extends TimesheetAbstractController
{
    #[Route(path: '/', defaults: ['page' => 1], name: 'timesheet', methods: ['GET'])]
    #[Route(path: '/page/{page}', requirements: ['page' => '[1-9]\d*'], name: 'timesheet_paginated', methods: ['GET'])]
    #[IsGranted('view_own_timesheet')]
    public function indexAction(int $page, Request $request): Response
    {
        $query = $this->createDefaultQuery();
        $query->setPage($page);

        return $this->index($query, $request, 'timesheet', 'timesheet_paginated', TimesheetMetaDisplayEvent::TIMESHEET);
    }

    #[Route(path: '/export/{exporter}', name: 'timesheet_export', methods: ['GET', 'POST'])]
    #[IsGranted('export_own_timesheet')]
    public function exportAction(string $exporter, Request $request, ServiceExport $serviceExport): Response
    {
        return $this->export($exporter, $request, $serviceExport);
    }

    #[Route(path: '/{id}/edit', name: 'timesheet_edit', methods: ['GET', 'POST'])]
    #[IsGranted('edit', 'entry')]
    public function editAction(Timesheet $entry, Request $request): Response
    {
        return $this->edit($entry, $request);
    }

    #[Route(path: '/{id}/duplicate', name: 'timesheet_duplicate', methods: ['GET', 'POST'])]
    #[IsGranted('duplicate', 'entry')]
    public function duplicateAction(Timesheet $entry, Request $request): Response
    {
        return $this->duplicate($entry, $request);
    }

    #[Route(path: '/multi-update', name: 'timesheet_multi_update', methods: ['POST'])]
    #[IsGranted('edit_own_timesheet')]
    public function multiUpdateAction(Request $request): Response
    {
        return $this->multiUpdate($request);
    }

    #[Route(path: '/multi-delete', name: 'timesheet_multi_delete', methods: ['POST'])]
    #[IsGranted('delete_own_timesheet')]
    public function multiDeleteAction(Request $request): Response
    {
        return $this->multiDelete($request);
    }

    #[Route(path: '/create', name: 'timesheet_create', methods: ['GET', 'POST'])]
    #[IsGranted('create_own_timesheet')]
    public function createAction(Request $request): Response
    {
        return $this->create($request);
    }

    /** Use the normal validated creation form for both reviewed and one-click submissions. */
    #[Route(path: '/outlook', name: 'outlook_entry', methods: ['GET', 'POST'])]
    #[IsGranted('create_own_timesheet')]
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function outlookEntry(Request $request, OutlookAccounts $accounts, OutlookGraph $graph, OutlookRecorder $recorder, TranslatorInterface $translator): Response
    {
        if (!$recorder->canRecord()) {
            throw $this->createAccessDeniedException();
        }
        $quick = $request->isMethod('POST') && $request->request->has('outlook_quick');
        if ($quick && !$this->isCsrfTokenValid('timesheet_edit', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $id = $request->query->getString('event');
        if ($id === '' || \strlen($id) > 1024) {
            throw $this->createNotFoundException();
        }
        $user = $this->getUser();
        try {
            [$connection, $access] = $accounts->access($user);
            $meeting = $graph->meeting($access, $id);
        } catch (\Exception) {
            if ($quick || $request->headers->get('X-Requested-With') === 'Kimai-Modal') {
                return new Response(null, Response::HTTP_SERVICE_UNAVAILABLE);
            }
            $this->flashWarning('outlook.unavailable');

            return $this->redirectToRoute('calendar');
        }
        if ($meeting === null || $meeting->id !== $id) {
            throw $this->createNotFoundException();
        }
        $back = ['date' => $meeting->begin->setTimezone($user->getDateTimezone())->format('Y-m-d')];
        $recorded = $recorder->recorded($user, $connection->key($meeting->occurrence));
        if ($recorded !== null) {
            if ($request->isXmlHttpRequest()) {
                return new Response(null, Response::HTTP_NO_CONTENT);
            }
            if ($request->isMethod('GET') && $this->isGranted('edit', $recorded)) {
                return $this->redirectToRoute('timesheet_edit', ['id' => $recorded->getId()]);
            }

            return $this->redirectToRoute('calendar', $back);
        }

        $entry = $recorder->prepare($user, $connection, $meeting);
        $action = $this->generateUrl('outlook_entry', ['event' => $id, 'version' => $recorder->version($connection, $meeting, $user)]);
        $options = $this->getCreateFormOptions($entry, $action);
        $options['preserve_initial_interval'] = true;
        if ($entry->getProject() === null) {
            $options['suggested_customer'] = $recorder->suggestedCustomer($user, $connection, $meeting);
        }
        $form = $this->createForm(TimesheetEditForm::class, $entry, $options);
        if ($meeting->series !== null) {
            $form->add('rememberSeries', CheckboxType::class, ['mapped' => false, 'required' => false, 'data' => true, 'label' => 'outlook.remember']);
        }
        if ($quick) {
            $values = $this->initialOutlookFormValues($form);
            if ($values === null) {
                return new Response(null, Response::HTTP_CONFLICT);
            }
            $values['_token'] = $request->request->getString('_token');
            $form->submit($values);
        } else {
            $form->handleRequest($request);
        }
        if (!$form->isSubmitted() && $request->query->getBoolean('review')) {
            $form->addError(new FormError($translator->trans('outlook.review', domain: 'flashmessages')));
        }
        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $version = $quick ? $request->request->getString('outlook_quick') : $request->query->getString('version');
                $remember = $form->has('rememberSeries') && $form->get('rememberSeries')->getData() === true;
                if ($recorder->save($user, $meeting, $entry, $version, $quick, $remember)) {
                    if ($quick) {
                        return new Response(null, Response::HTTP_NO_CONTENT);
                    }
                    $this->flashSuccess('action.update.success');

                    return $this->redirectToRoute('calendar', $back);
                }
                if ($quick) {
                    return new Response(null, Response::HTTP_CONFLICT);
                }

                return $this->redirectToRoute('outlook_entry', ['event' => $id, 'review' => 1]);
            } catch (\Exception $ex) {
                $this->handleFormUpdateException($ex, $form);
            }
        }

        if ($quick) {
            return new Response(null, Response::HTTP_CONFLICT);
        }

        $response = $this->render('timesheet/edit.html.twig', [
            'page_setup' => $this->createPageSetup(), 'route_back' => 'calendar', 'timesheet' => $entry,
            'form' => $form->createView(), 'template' => $this->getTrackingMode()->getEditTemplate(),
        ]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /** @return array<string, mixed>|null The prepared form defaults, or null if a field needs user input. */
    private function initialOutlookFormValues(FormInterface $form): ?array
    {
        $values = [];
        foreach ($form as $name => $field) {
            if ($field->isDisabled()) {
                continue;
            }
            $config = $field->getConfig();
            // Expanded choices submit their selected value(s) as one group.
            if ($config->getCompound() && !$config->getOption('expanded', false)) {
                $value = $this->initialOutlookFormValues($field);
                if ($value === null) {
                    return null;
                }
            } else {
                $value = $field->getViewData();
                if ($field->isRequired() && ($value === null || $value === '' || $value === [])) {
                    return null;
                }
            }
            $values[$name] = $value;
        }

        return $values;
    }

    protected function getCreateForm(Timesheet $entry): FormInterface
    {
        return $this->generateCreateForm($entry, TimesheetEditForm::class, $this->generateUrl('timesheet_create'));
    }

    protected function getDuplicateForm(Timesheet $entry, Timesheet $original): FormInterface
    {
        return $this->generateCreateForm($entry, TimesheetEditForm::class, $this->generateUrl('timesheet_duplicate', ['id' => $original->getId()]));
    }
}
