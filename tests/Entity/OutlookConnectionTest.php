<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Entity;

use App\Entity\OutlookConnection;
use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class OutlookConnectionTest extends TestCase
{
    public function testChoicesAreScopedToTheMailboxAndSeries(): void
    {
        $connection = new OutlookConnection(new User(), 'mailbox', 'old');
        $other = new OutlookConnection(new User(), 'other', 'unused');
        self::assertTrue($connection->matchesMailbox('mailbox'));
        self::assertFalse($connection->matchesMailbox('other'));
        $connection->renew('new');
        self::assertSame('new', $connection->credentials());
        self::assertNotSame($connection->key('id'), $other->key('id'));
        $connection->remember('series', 1, 2, 3);
        self::assertSame([1, 2, 3], $connection->assignment('series'));
        self::assertNull($connection->assignment(null));
        self::assertNull($other->assignment('series'));
        $connection->observeCustomer('customer.test', 1);
        $connection->observeCustomer('customer.test', 1);
        self::assertSame(1, $connection->domainCustomer('customer.test'));
        self::assertNull($other->domainCustomer('customer.test'));
        $connection->observeCustomer('customer.test', 2);
        $connection->observeCustomer('customer.test', 1);
        self::assertSame(0, $connection->domainCustomer('customer.test'));
    }
}
