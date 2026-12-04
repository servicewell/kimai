<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Calendar;

use App\Calendar\OutlookAccounts;
use App\Calendar\OutlookGraph;
use App\Calendar\OutlookMailboxException;
use App\Entity\User;
use App\Tests\KernelTestTrait;
use App\Tests\Mocks\OutlookHttpClient;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

#[Group('integration')]
final class OutlookAccountsTest extends KernelTestCase
{
    use KernelTestTrait;

    public function testReconnectOnlyUpdatesAnExistingMatchingMailbox(): void
    {
        $http = new OutlookHttpClient();
        $em = $this->getEntityManager();
        $accounts = new OutlookAccounts($em, new OutlookGraph($http, OutlookGraphTest::TENANT, 'client', 'secret'), 'key');
        $user = $this->getUserByRole();
        $accounts->connect($user, 'code', 'verifier', 'https://localhost/cb');
        $connection = $accounts->connection($user);
        self::assertNotNull($connection);
        $connection->remember('daily', 1, 2, 3);
        $connection->observeCustomer('customer.test', 1);
        $em->flush();
        $before = $connection->credentials();
        $http->setResponseFactory([
            new MockResponse('{"access_token":"new","refresh_token":"refresh","expires_in":3600}'),
            new MockResponse(json_encode(['id' => 'different-calendar', 'owner' => ['address' => $user->getEmail()]], JSON_THROW_ON_ERROR)),
        ]);
        try {
            $accounts->connect($user, 'code', 'verifier', 'https://localhost/cb', reconnect: true);
            self::fail('A different mailbox must not replace the connection');
        } catch (OutlookMailboxException $error) {
            self::assertSame(OutlookMailboxException::DIFFERENT_MAILBOX, $error->getMessage());
        }
        $em->refresh($connection);
        self::assertSame($before, $connection->credentials());
        self::assertSame([1, 2, 3], $connection->assignment('daily'));
        self::assertSame(1, $connection->domainCustomer('customer.test'));

        $accounts->disconnect($user);
        $this->expectException(ConflictHttpException::class);
        $accounts = new OutlookAccounts($em, new OutlookGraph(new OutlookHttpClient(), OutlookGraphTest::TENANT, 'client', 'secret'), 'key');
        $accounts->connect($user, 'late-code', 'verifier', 'https://localhost/cb', reconnect: true);
    }

    public function testConnectionRenewalIsolationAndDisconnect(): void
    {
        $http = new OutlookHttpClient(expires: 1);
        $accounts = new OutlookAccounts($this->getEntityManager(), new OutlookGraph($http, OutlookGraphTest::TENANT, 'client', 'secret'), 'encryption-key');
        $user = $this->getUserByRole();
        $accounts->connect($user, 'code', 'verifier', 'https://localhost/cb');
        $connection = $accounts->connection($user);
        self::assertNotNull($connection);
        $before = $connection->credentials();
        self::assertStringNotContainsString('fixture-renew', $before);
        self::assertSame('fixture-access', $accounts->access($user)[1]);
        self::assertNotSame($before, $connection->credentials());
        self::assertNull($accounts->connection($this->getUserByRole(User::ROLE_TEAMLEAD)));
        $accounts->disconnect($user);
        self::assertNull($accounts->connection($user));
        $this->expectException(ConflictHttpException::class);
        $accounts->access($user);
    }
}
