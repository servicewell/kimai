<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'kimai2_outlook_connection')]
class OutlookConnection
{
    /** @var array<string, array{int, int, int}|int> Series assignments and domain-prefixed customer observations. */
    #[ORM\Column(type: Types::JSON)]
    private array $assignments = [];

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(length: 64)]
        private string $mailbox,
        #[ORM\Column(type: Types::TEXT)]
        private string $credentials,
    ) {
    }

    /** Namespace provider IDs by mailbox, including across reconnects. */
    public function key(string $providerId): string
    {
        return hash('sha256', $this->mailbox . "\0" . $providerId);
    }

    public function matchesMailbox(string $mailbox): bool
    {
        return $this->mailbox === $mailbox;
    }

    public function credentials(): string
    {
        return $this->credentials;
    }

    public function renew(string $credentials): void
    {
        $this->credentials = $credentials;
    }

    /** @return array{int, int, int}|null */
    public function assignment(?string $series): ?array
    {
        $assignment = $series === null ? null : ($this->assignments[$this->key($series)] ?? null);

        return \is_array($assignment) ? $assignment : null;
    }

    public function remember(string $series, int $customer, int $project, int $activity): void
    {
        $this->assignments[$this->key($series)] = [$customer, $project, $activity];
    }

    /** A zero marks a domain used for multiple customers, even if a later choice repeats. */
    public function domainCustomer(?string $domain): ?int
    {
        $value = $domain === null ? null : ($this->assignments['domain:' . $this->key($domain)] ?? null);

        return \is_int($value) ? $value : null;
    }

    public function observeCustomer(string $domain, int $customer): void
    {
        $previous = $this->domainCustomer($domain);
        $this->assignments['domain:' . $this->key($domain)] = $previous === null || $previous === $customer ? $customer : 0;
    }
}
