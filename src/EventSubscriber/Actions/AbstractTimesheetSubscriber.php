<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\EventSubscriber\Actions;

use App\Configuration\SystemConfiguration;
use App\Entity\Timesheet;
use App\Event\PageActionsEvent;
use App\Timesheet\TimesheetService;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * @internal
 */
abstract class AbstractTimesheetSubscriber extends AbstractActionsSubscriber
{
    public function __construct(
        AuthorizationCheckerInterface $auth,
        UrlGeneratorInterface $urlGenerator,
        private readonly TimesheetService $timesheetService,
        private readonly SystemConfiguration $configuration,
    ) {
        parent::__construct($auth, $urlGenerator);
    }

    protected function timesheetActions(PageActionsEvent $event, string $routeEdit, string $routeDuplicate): void
    {
        $payload = $event->getPayload();

        /** @var Timesheet $timesheet */
        $timesheet = $payload['timesheet'];
        if ($timesheet->getId() !== null) {
            if ($timesheet->isRunning() && $this->isGranted('stop', $timesheet)) {
                $event->addAction('stop', ['url' => '#', 'class' => 'api-link dd-ts-stop', 'attr' => ['data-event' => 'kimai.timesheetStop kimai.timesheetUpdate', 'data-href' => $this->path('stop_timesheet', ['id' => $timesheet->getId()]), 'data-method' => 'PATCH', 'data-msg-error' => 'timesheet.stop.error', 'data-msg-success' => 'timesheet.stop.success']]);
            }

            if (!$timesheet->isRunning() && $this->isGranted('start', $timesheet)) {
                $event->addAction('repeat', [
                    'title' => $event->isView('calendar') ? 'continue_to_work_on' : 'repeat',
                    'url' => '#',
                    'class' => 'api-link dd-ts-repeat',
                    'attr' => [
                        'data-payload' => '{"copy": "all"}',
                        'data-event' => 'kimai.timesheetStart kimai.timesheetUpdate',
                        'data-href' => $this->path('restart_timesheet', ['id' => $timesheet->getId()]),
                        'data-method' => 'PATCH',
                        'data-msg-error' => 'timesheet.start.error',
                        'data-msg-success' => 'timesheet.start.success',
                    ],
                ]);
            }

            if ($this->isGranted('edit', $timesheet)) {
                $event->addEdit($this->path($routeEdit, ['id' => $timesheet->getId()]), !$event->isView('edit'), 'dd-ts-edit');
            }

            if ($this->isGranted('duplicate', $timesheet)) {
                $class = $event->isView('edit') ? '' : 'modal-ajax-form';
                $event->addAction('copy', ['title' => 'copy', 'url' => $this->path($routeDuplicate, ['id' => $timesheet->getId()]), 'class' => $class . ' dd-ts-duplicate']);
                if ($event->isView('calendar') && !$timesheet->isRunning() && $this->configuration->isTimesheetAllowOverlappingRecords() && $this->timesheetService->getActiveTrackingMode()->canUpdateTimesWithAPI()) {
                    $event->addAction('calendar.quick_copy', [
                        'url' => $this->path('duplicate_timesheet', ['id' => $timesheet->getId()]),
                        'class' => 'dd-ts-quick-copy',
                    ]);
                }
            }

            if ($event->isView('calendar') && $this->timesheetService->canSplitTimesheet($timesheet)) {
                $event->addAction('split_timesheet', [
                    'url' => $this->path('split_timesheet', ['id' => $timesheet->getId()]),
                    'class' => 'api-link dd-ts-split',
                    'attr' => [
                        'data-event' => 'kimai.timesheetUpdate',
                        'data-method' => 'PATCH',
                        'data-payload' => json_encode([
                            'begin' => $timesheet->getBegin()?->getTimestamp(),
                            'end' => $timesheet->getEnd()?->getTimestamp(),
                        ], JSON_THROW_ON_ERROR),
                    ],
                ]);
            }

            if ($event->countActions() > 0) {
                $event->addDivider();
            }

            if (($event->isIndexView() || $event->isView('calendar')) && $this->isGranted('delete', $timesheet)) {
                $event->addAction('trash', [
                    'url' => $this->path('delete_timesheet', ['id' => $timesheet->getId()]),
                    'class' => 'api-link text-red dd-ts-trash',
                    'attr' => [
                        'data-event' => 'kimai.timesheetDelete',
                        'data-method' => 'DELETE',
                        'data-question' => 'confirm.delete',
                        'data-msg-error' => 'action.delete.error',
                        'data-msg-success' => 'action.delete.success'
                    ]
                ]);
            }
        }
    }
}
