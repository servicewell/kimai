<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Mocks;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Graph transport for offline calendar, authorization and browser tests. */
final class OutlookHttpClient extends MockHttpClient
{
    public function __construct(string $email = 'john_user@example.com', int $expires = 3600)
    {
        parent::__construct(static function (string $method, string $url) use ($email, $expires): MockResponse {
            $path = parse_url($url, PHP_URL_PATH);
            $payload = match ($path) {
                '/11111111-1111-1111-1111-111111111111/oauth2/v2.0/token' => ['access_token' => 'fixture-access', 'refresh_token' => 'fixture-renew', 'expires_in' => $expires],
                '/v1.0/me/calendar' => ['id' => 'fixture-calendar', 'owner' => ['address' => $email]],
                '/v1.0/me/calendarView' => ['value' => [self::event('first'), self::event('second'), self::event('private')]],
                '/v1.0/me/calendar/events/first' => self::event('first'),
                '/v1.0/me/calendar/events/second' => self::event('second'),
                '/v1.0/me/calendar/events/private' => self::event('private'),
                '/v1.0/me/calendar/events/external', '/v1.0/me/calendar/events/colleague', '/v1.0/me/calendar/events/another' => self::event(basename($path)),
                default => throw new \LogicException('Unexpected fixture request'),
            };

            return new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR));
        });
    }

    /** @return array<string, mixed> */
    public static function event(string $id): array
    {
        $date = $id === 'first' ? '2026-10-24' : '2026-10-25';

        return [
            'id' => $id, 'iCalUId' => 'uid-' . $id, 'seriesMasterId' => \in_array($id, ['external', 'colleague', 'another'], true) ? null : 'series',
            'start' => ['dateTime' => $date . 'T09:00:17.0000000', 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $date . 'T09:30:29.0000000', 'timeZone' => 'UTC'],
            'subject' => $id === 'private' ? 'Sensitive subject' : 'Project meeting ' . $id,
            'sensitivity' => $id === 'private' ? 'private' : 'normal',
            'isOrganizer' => false,
            'organizer' => ['emailAddress' => ['address' => $id === 'colleague' ? 'manager@example.com' : $id . '@Customer.TEST']],
            'isAllDay' => false, 'isCancelled' => false, 'responseStatus' => ['response' => 'accepted'],
        ];
    }
}
