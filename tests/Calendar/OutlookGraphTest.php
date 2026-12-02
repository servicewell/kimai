<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Calendar;

use App\Calendar\OutlookGraph;
use App\Calendar\OutlookMailboxException;
use App\Tests\Mocks\OutlookHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class OutlookGraphTest extends TestCase
{
    public const TENANT = '11111111-1111-1111-1111-111111111111';

    public function testDelegatedFlowAndOwner(): void
    {
        $graph = new OutlookGraph(new OutlookHttpClient(), self::TENANT, 'client', 'secret');
        self::assertTrue($graph->enabled());
        parse_str((string) parse_url($graph->authorize('https://localhost/cb', 'state', 'verifier', 'john_user@example.com'), PHP_URL_QUERY), $params);
        self::assertSame('S256', $params['code_challenge_method']);
        self::assertSame('state', $params['state']);
        self::assertSame('https://graph.microsoft.com/Calendars.ReadBasic offline_access', $params['scope']);
        self::assertSame('fixture-access', $graph->token(['code' => 'fixture'])['access']);
        self::assertSame(64, \strlen($graph->mailbox('fixture-access', 'JOHN_USER@example.com')));
        self::assertSame('first', $graph->meeting('fixture-access', 'first')?->id);
        $this->expectException(OutlookMailboxException::class);
        $this->expectExceptionMessage(OutlookMailboxException::MISMATCH);
        $graph->mailbox('fixture-access', 'different@example.com');
    }

    public function testUnavailableMailboxInSelectedTenant(): void
    {
        $response = new MockResponse('{"error":{"code":"MailboxNotEnabledForRESTAPI"}}', ['http_code' => 404]);
        $graph = new OutlookGraph(new MockHttpClient($response), self::TENANT, 'client', 'secret');
        $this->expectException(OutlookMailboxException::class);
        $this->expectExceptionMessage(OutlookMailboxException::UNAVAILABLE);
        $graph->mailbox('fixture-access', 'john_user@example.com');
    }

    public function testPagingAndDuplicateOccurrences(): void
    {
        $first = OutlookHttpClient::event('first');
        $second = OutlookHttpClient::event('second');
        $http = new MockHttpClient([
            new MockResponse(json_encode(['value' => [$first], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/me/calendarView?$skiptoken=fixture'], JSON_THROW_ON_ERROR)),
            new MockResponse(json_encode(['value' => [$first, $second]], JSON_THROW_ON_ERROR)),
        ]);
        $graph = new OutlookGraph($http, self::TENANT, 'client', 'secret');
        $meetings = $graph->meetings('fixture', new \DateTimeImmutable('2026-10-23'), new \DateTimeImmutable('2026-10-26'));
        self::assertCount(2, $meetings);
        self::assertSame($meetings[0]->series, $meetings[1]->series);
        self::assertNotSame($meetings[0]->occurrence, $meetings[1]->occurrence);
    }

    public function testOnlyEventDetailsRequestOrganizerInformation(): void
    {
        $detail = new MockResponse(json_encode(OutlookHttpClient::event('first'), JSON_THROW_ON_ERROR));
        $list = new MockResponse('{"value":[]}');
        $graph = new OutlookGraph(new MockHttpClient([$list, $detail]), self::TENANT, 'client', 'secret');
        $graph->meetings('fixture', new \DateTimeImmutable('2026-10-23'), new \DateTimeImmutable('2026-10-26'));
        $graph->meeting('fixture', 'first');
        foreach ([[$list, false], [$detail, true]] as [$response, $expectOrganizer]) {
            parse_str((string) parse_url($response->getRequestUrl(), PHP_URL_QUERY), $query);
            self::assertIsString($query['$select']);
            $fields = explode(',', $query['$select']);
            self::assertSame($expectOrganizer, \in_array('organizer', $fields, true));
            self::assertSame($expectOrganizer, \in_array('isOrganizer', $fields, true));
            self::assertNotContains('attendees', $fields);
        }
    }

    public function testExpiredAndRefusedGrantsDoNotYieldTokens(): void
    {
        $http = new MockHttpClient(new MockResponse('{"error":"invalid_grant"}', ['http_code' => 400]));
        $graph = new OutlookGraph($http, self::TENANT, 'client', 'secret');
        $this->expectException(\Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface::class);
        $graph->token(['refresh_token' => 'revoked', 'grant_type' => 'refresh_token']);
    }
}
