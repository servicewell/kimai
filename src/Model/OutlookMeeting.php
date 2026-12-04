<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Model;

/** The timed, displayable part of an Outlook event. Graph is requested in UTC. */
final class OutlookMeeting
{
    private function __construct(
        public readonly string $id,
        public readonly string $occurrence,
        public readonly ?string $series,
        public readonly ?string $subject,
        public readonly \DateTimeImmutable $begin,
        public readonly \DateTimeImmutable $end,
        private readonly ?string $organizerDomain,
    ) {
    }

    /** @param array<array-key, mixed> $event */
    public static function fromGraph(array $event): ?self
    {
        $status = $event['responseStatus'] ?? null;
        if (($event['isCancelled'] ?? true) || ($event['isAllDay'] ?? true) || (\is_array($status) && ($status['response'] ?? '') === 'declined')) {
            return null;
        }
        $id = $event['id'] ?? null;
        $occurrence = $event['iCalUId'] ?? null;
        $begin = self::utc($event['start'] ?? null);
        $end = self::utc($event['end'] ?? null);
        if (!\is_string($id) || $id === '' || !\is_string($occurrence) || $occurrence === '' || $begin === null || $end === null || $end <= $begin) {
            return null;
        }
        $subject = ($event['sensitivity'] ?? null) === 'normal' ? ($event['subject'] ?? null) : null;
        $series = $event['seriesMasterId'] ?? null;

        $domain = null;
        $organizer = $event['organizer'] ?? null;
        if (($event['sensitivity'] ?? null) === 'normal' && ($event['isOrganizer'] ?? null) === false && \is_array($organizer)) {
            $email = $organizer['emailAddress'] ?? null;
            $domain = \is_array($email) ? self::emailDomain($email['address'] ?? null) : null;
        }

        return new self($id, $occurrence, \is_string($series) ? $series : null, \is_string($subject) ? $subject : null, $begin, $end, $domain);
    }

    public function externalOrganizerDomain(?string $mailboxAddress): ?string
    {
        $own = self::emailDomain($mailboxAddress);
        $domain = $this->organizerDomain;
        if ($own === null || $domain === null || $domain === $own || str_ends_with($domain, '.' . $own) || str_ends_with($own, '.' . $domain)) {
            return null;
        }

        return $domain;
    }

    private static function emailDomain(mixed $address): ?string
    {
        if (!\is_string($address) || filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return strtolower(substr($address, (int) strrpos($address, '@') + 1));
    }

    private static function utc(mixed $value): ?\DateTimeImmutable
    {
        if (!\is_array($value) || ($value['timeZone'] ?? null) !== 'UTC' || !\is_string($value['dateTime'] ?? null)) {
            return null;
        }

        return new \DateTimeImmutable($value['dateTime'], new \DateTimeZone('UTC'));
    }
}
