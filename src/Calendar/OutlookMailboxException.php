<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Calendar;

final class OutlookMailboxException extends \UnexpectedValueException
{
    public const UNAVAILABLE = 'outlook.mailbox_unavailable';
    public const MISMATCH = 'outlook.mailbox_mismatch';
    public const DIFFERENT_MAILBOX = 'outlook.different_mailbox';
}
