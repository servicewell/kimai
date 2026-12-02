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
use App\Entity\User;
use App\Tests\KernelTestTrait;
use App\Tests\Mocks\OutlookHttpClient;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

#[Group('integration')]
final class OutlookAccountsTest extends KernelTestCase
{
    use KernelTestTrait;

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
