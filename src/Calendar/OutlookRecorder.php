<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Calendar;

use App\Entity\Activity;
use App\Entity\Customer;
use App\Entity\OutlookConnection;
use App\Entity\OutlookRecording;
use App\Entity\Project;
use App\Entity\Timesheet;
use App\Entity\User;
use App\Model\OutlookMeeting;
use App\Repository\TimesheetRepository;
use App\Security\RolePermissionManager;
use App\Timesheet\TimesheetService;
use Doctrine\ORM\EntityManagerInterface;

final class OutlookRecorder
{
    public function __construct(
        private OutlookAccounts $accounts,
        private EntityManagerInterface $em,
        private TimesheetService $timesheets,
        private TimesheetRepository $repository,
        private RolePermissionManager $permissions,
    ) {
    }

    /** @return array{Project, Activity}|null Only return choices the user can still record against. */
    public function mapping(User $user, OutlookConnection $connection, OutlookMeeting $meeting): ?array
    {
        $ids = $connection->assignment($meeting->series);
        if ($ids === null) {
            return null;
        }
        $project = $this->em->find(Project::class, $ids[1]);
        $activity = $this->em->find(Activity::class, $ids[2]);
        if ($project === null || $activity === null || $project->getCustomer()?->getId() !== $ids[0] || !$this->allowed($user, $project, $activity)) {
            return null;
        }

        return [$project, $activity];
    }

    private function allowed(User $user, ?Project $project, ?Activity $activity): bool
    {
        return $project !== null && $activity !== null && $project->isVisible() && $activity->isVisible()
            && $project->getCustomer()?->isVisible() === true
            && ($activity->getProject() === $project || ($activity->isGlobal() && $project->isGlobalActivities()))
            && $this->permissions->checkTeamAccessProject($project, $user)
            && $this->permissions->checkTeamAccessActivity($activity, $user);
    }

    public function canRecord(): bool
    {
        $mode = $this->timesheets->getActiveTrackingMode();

        return $mode->canEditBegin() && ($mode->canEditEnd() || $mode->canEditDuration());
    }

    /** Share tracking defaults and meta-field definitions with the regular creation form. */
    public function prepare(User $user, OutlookConnection $connection, OutlookMeeting $meeting): Timesheet
    {
        $entry = $this->timesheets->prepareNewTimesheet($this->timesheets->createNewTimesheet($user));
        $zone = $user->getDateTimezone();
        $entry->setBegin(\DateTime::createFromImmutable($meeting->begin->setTimezone($zone)));
        $entry->setEnd(\DateTime::createFromImmutable($meeting->end->setTimezone($zone)));
        $entry->setDuration(null);
        $assignment = $this->mapping($user, $connection, $meeting);
        if ($assignment !== null) {
            $entry->setProject($assignment[0]);
            $entry->setActivity($assignment[1]);
        }

        return $entry;
    }

    public function suggestedCustomer(User $user, OutlookConnection $connection, OutlookMeeting $meeting): ?Customer
    {
        $id = $connection->domainCustomer($meeting->externalOrganizerDomain($user->getEmail()));
        if ($id === null || $id === 0) {
            return null;
        }
        $customer = $this->em->find(Customer::class, $id);

        return $customer !== null && $customer->isVisible() && $this->permissions->checkTeamAccessCustomer($customer, $user) ? $customer : null;
    }

    public function recorded(User $user, string $key): ?Timesheet
    {
        return $this->em->find(OutlookRecording::class, ['user' => $user, 'occurrence' => $key])?->entry();
    }

    /**
     * Load all recording links for the visible interval in batches.
     * @param OutlookMeeting[] $meetings
     * @return array<string, Timesheet>
     */
    public function recordedMeetings(User $user, OutlookConnection $connection, array $meetings): array
    {
        $result = [];
        $keys = array_map(static fn (OutlookMeeting $meeting): string => $connection->key($meeting->occurrence), $meetings);
        foreach (array_chunk($keys, 500) as $chunk) {
            /** @var OutlookRecording[] $rows */
            $rows = $this->em->createQuery('SELECT r, t FROM App\Entity\OutlookRecording r JOIN r.entry t WHERE r.user = :user AND r.occurrence IN (:keys)')
                ->setParameter('user', $user)->setParameter('keys', $chunk)->getResult();
            foreach ($rows as $recording) {
                $result[$recording->key()] = $recording->entry();
            }
        }

        return $result;
    }

    /** Invalidate an action when the mailbox, interval or remembered assignment changes. */
    public function version(OutlookConnection $connection, OutlookMeeting $meeting, ?User $reviewer = null): string
    {
        $domain = $reviewer === null ? null : $meeting->externalOrganizerDomain($reviewer->getEmail());

        return hash('sha256', json_encode([
            $connection->key($meeting->occurrence), $meeting->begin->getTimestamp(), $meeting->end->getTimestamp(),
            $meeting->series, $connection->assignment($meeting->series),
            $domain, $connection->domainCustomer($domain),
        ], JSON_THROW_ON_ERROR));
    }

    /** Return false when the displayed choice needs a fresh manual review. */
    public function save(User $user, OutlookMeeting $meeting, Timesheet $entry, string $version, bool $quick, bool $remember): bool
    {
        return $this->accounts->locked($user, function (?OutlookConnection $connection) use ($user, $meeting, $entry, $version, $quick, $remember): bool {
            if ($connection === null || !$this->canRecord() || $entry->getUser() !== $user || $entry->getEnd() === null) {
                return false;
            }
            $key = $connection->key($meeting->occurrence);
            if ($this->recorded($user, $key) !== null) {
                return true;
            }
            if (!hash_equals($this->version($connection, $meeting, $quick ? null : $user), $version)) {
                return false;
            }
            if ($quick) {
                $saved = $this->mapping($user, $connection, $meeting);
                if ($meeting->begin->getTimestamp() > time() || $saved === null || $saved !== [$entry->getProject(), $entry->getActivity()]
                    || $entry->getBegin()?->getTimestamp() !== $meeting->begin->getTimestamp()
                    || $entry->getEnd()->getTimestamp() !== $meeting->end->getTimestamp() || $this->repository->hasRecordForTime($entry)) {
                    return false;
                }
                foreach ($this->repository->getActiveEntries($user) as $timer) {
                    if ($timer->getBegin() !== null && $timer->getBegin() < $entry->getEnd()) {
                        return false;
                    }
                }
            }
            $entry->setTimeRoundingEnabled(false);
            $this->timesheets->saveTimesheet($entry);
            $this->em->persist(new OutlookRecording($user, $key, $entry));
            $customer = $entry->getProject()?->getCustomer()?->getId();
            $project = $entry->getProject()?->getId();
            $activity = $entry->getActivity()?->getId();
            $domain = $meeting->externalOrganizerDomain($user->getEmail());
            if (!$quick && $domain !== null && $customer !== null) {
                $connection->observeCustomer($domain, $customer);
            }
            if ($remember && $meeting->series !== null && $customer !== null && $project !== null && $activity !== null) {
                $connection->remember($meeting->series, $customer, $project, $activity);
            }
            $this->em->flush();

            return true;
        });
    }
}
