<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Calendar;

use App\Model\OutlookMeeting;
use Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Tenant-specific delegated calendar client. Only the default mailbox is used. */
final class OutlookGraph
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0/me/';
    private const FIELDS = 'id,iCalUId,seriesMasterId,subject,start,end,isAllDay,isCancelled,responseStatus,sensitivity';
    private const SCOPE = 'https://graph.microsoft.com/Calendars.ReadBasic offline_access';

    /** @param array<string, array{tenant: string, clientId: string, managedIdentityClientId: string}> $managedIdentityProfiles */
    public function __construct(
        private HttpClientInterface $http,
        private string $tenant,
        private string $clientId,
        private string $clientSecret,
        private string $managedIdentityClientId = '',
        string $defaultUri = '',
        array $managedIdentityProfiles = [],
    ) {
        $profile = $managedIdentityProfiles[rtrim($defaultUri, '/')] ?? null;
        if ($profile !== null && $tenant === '' && $clientId === '' && $clientSecret === '' && $managedIdentityClientId === '') {
            $this->tenant = $profile['tenant'];
            $this->clientId = $profile['clientId'];
            $this->managedIdentityClientId = $profile['managedIdentityClientId'];
        }
    }

    public function enabled(): bool
    {
        return preg_match('/^[a-f0-9-]{36}$/iD', $this->tenant) === 1 && $this->clientId !== '' && ($this->clientSecret !== '' || $this->managedIdentityClientId !== '');
    }

    /** Redirect to the existing work session with a one-time challenge. */
    public function authorize(string $callback, string $state, string $verifier, string $email): string
    {
        return $this->endpoint('authorize') . '?' . http_build_query([
            'client_id' => $this->clientId, 'response_type' => 'code', 'scope' => self::SCOPE,
            'redirect_uri' => $callback, 'state' => $state, 'login_hint' => $email,
            'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
        ]);
    }

    /**
     * @param array<string, string> $grant
     * @return array{access: string, refresh: string, expires: int}
     */
    public function token(array $grant): array
    {
        $result = $this->http->request('POST', $this->endpoint('token'), [
            'max_redirects' => 0, 'max_duration' => 12,
            'body' => $this->clientCredentials() + ['client_id' => $this->clientId, 'scope' => self::SCOPE] + $grant,
        ])->toArray();
        $access = $result['access_token'] ?? null;
        $refresh = $result['refresh_token'] ?? $grant['refresh_token'] ?? null;
        $ttl = $result['expires_in'] ?? null;
        if (!\is_string($access) || $access === '' || !\is_string($refresh) || $refresh === '' || !is_numeric($ttl)) {
            throw new \UnexpectedValueException('Incomplete Outlook grant');
        }

        return ['access' => $access, 'refresh' => $refresh, 'expires' => time() + (int) $ttl];
    }

    /** @return array<string, string> */
    private function clientCredentials(): array
    {
        if ($this->managedIdentityClientId === '') {
            return ['client_secret' => $this->clientSecret];
        }

        $identity = $this->http->request('GET', 'http://169.254.169.254/metadata/identity/oauth2/token', [
            'headers' => ['Metadata' => 'true'],
            'query' => [
                'api-version' => '2018-02-01',
                'resource' => 'api://AzureADTokenExchange',
                'client_id' => $this->managedIdentityClientId,
            ],
            'no_proxy' => '169.254.169.254',
            'max_redirects' => 0,
            'max_duration' => 5,
        ])->toArray();
        $assertion = $identity['access_token'] ?? null;
        if (!\is_string($assertion) || $assertion === '') {
            throw new \UnexpectedValueException('Missing Azure managed identity assertion');
        }

        return [
            'client_assertion_type' => 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer',
            'client_assertion' => $assertion,
        ];
    }

    /** Bind only the mailbox owned by the signed-in Kimai user. */
    public function mailbox(string $token, string $email): string
    {
        try {
            $calendar = $this->read(self::GRAPH . 'calendar?$select=id,owner', $token);
        } catch (ClientExceptionInterface $error) {
            $response = $error->getResponse();
            if ($response->getStatusCode() === 404 && ($response->toArray(false)['error']['code'] ?? null) === 'MailboxNotEnabledForRESTAPI') {
                throw new OutlookMailboxException(OutlookMailboxException::UNAVAILABLE, previous: $error);
            }
            throw $error;
        }
        $owner = $calendar['owner'] ?? null;
        $address = \is_array($owner) ? ($owner['address'] ?? null) : null;
        $id = $calendar['id'] ?? null;
        if (!\is_string($address) || $address === '' || !\is_string($id) || $id === '') {
            throw new \UnexpectedValueException('Incomplete Outlook calendar metadata');
        }
        if ($email === '' || strcasecmp($email, $address) !== 0) {
            throw new OutlookMailboxException(OutlookMailboxException::MISMATCH);
        }

        return hash('sha256', $this->tenant . "\0" . $id);
    }

    /** @return OutlookMeeting[] */
    public function meetings(string $token, \DateTimeImmutable $begin, \DateTimeImmutable $end): array
    {
        if ($end <= $begin || $end > $begin->modify('+63 days')) {
            throw new \InvalidArgumentException('Invalid calendar range');
        }
        $url = self::GRAPH . 'calendarView?' . http_build_query([
            'startDateTime' => $begin->format(DATE_ATOM), 'endDateTime' => $end->format(DATE_ATOM),
            '$select' => self::FIELDS, '$top' => 250,
        ]);
        $events = [];
        for ($page = 0; $page < 40; ++$page) {
            $data = $this->read($url, $token);
            if (!\is_array($data['value'] ?? null)) {
                throw new \UnexpectedValueException('Incomplete Outlook calendar page');
            }
            foreach ($data['value'] as $row) {
                if (\is_array($row) && null !== ($meeting = OutlookMeeting::fromGraph($row))) {
                    $events[$meeting->occurrence] = $meeting;
                }
            }
            $next = $data['@odata.nextLink'] ?? null;
            if ($next === null) {
                return array_values($events);
            }
            if (!\is_string($next) || !str_starts_with($next, 'https://graph.microsoft.com/v1.0/')) {
                throw new \UnexpectedValueException('Unexpected Outlook pagination URL');
            }
            $url = $next;
        }

        throw new \LengthException('Too many Outlook calendar pages');
    }

    public function meeting(string $token, string $id): ?OutlookMeeting
    {
        return OutlookMeeting::fromGraph($this->read(self::GRAPH . 'calendar/events/' . rawurlencode($id) . '?$select=' . self::FIELDS . ',organizer,isOrganizer', $token));
    }

    /** @return array<string, mixed> */
    private function read(string $url, string $token): array
    {
        return $this->http->request('GET', $url, [
            'auth_bearer' => $token, 'max_redirects' => 0, 'max_duration' => 12,
            'headers' => ['Prefer' => 'IdType="ImmutableId", outlook.timezone="UTC"'],
        ])->toArray();
    }

    private function endpoint(string $action): string
    {
        if (!$this->enabled()) {
            throw new \LogicException('Outlook is not configured');
        }

        return 'https://login.microsoftonline.com/' . $this->tenant . '/oauth2/v2.0/' . $action;
    }
}
