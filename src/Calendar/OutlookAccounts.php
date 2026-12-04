<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Calendar;

use App\Entity\OutlookConnection;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Handles account changes, credential rotation and serialization of imports for one user. */
final class OutlookAccounts
{
    public function __construct(private EntityManagerInterface $em, private OutlookGraph $graph, private string $secret)
    {
    }

    public function connection(User $user): ?OutlookConnection
    {
        return $this->em->find(OutlookConnection::class, $user->getId());
    }

    /** Exchange the single-use grant and verify the owner before persisting credentials. */
    public function connect(User $user, string $code, string $verifier, string $callback, bool $reconnect = false): void
    {
        $tokens = $this->graph->token(['grant_type' => 'authorization_code', 'code' => $code, 'code_verifier' => $verifier, 'redirect_uri' => $callback]);
        $mailbox = $this->graph->mailbox($tokens['access'], $user->getEmail() ?? '');
        $this->locked($user, function (?OutlookConnection $existing) use ($user, $mailbox, $tokens, $reconnect): void {
            if ($reconnect) {
                if ($existing === null) {
                    throw new ConflictHttpException('The Outlook connection was removed');
                }
                if (!$existing->matchesMailbox($mailbox)) {
                    throw new OutlookMailboxException(OutlookMailboxException::DIFFERENT_MAILBOX);
                }
                $existing->renew($this->seal($user, $tokens));
            } elseif ($existing !== null) {
                throw new ConflictHttpException('Disconnect the existing Outlook account first');
            } else {
                $this->em->persist(new OutlookConnection($user, $mailbox, $this->seal($user, $tokens)));
            }
            $this->em->flush();
        });
    }

    public function disconnect(User $user): void
    {
        $this->locked($user, function (?OutlookConnection $connection): void {
            if ($connection !== null) {
                $this->em->remove($connection);
                $this->em->flush();
            }
        });
    }

    /** @return array{OutlookConnection, string} The connection and its current Graph access token. */
    public function access(User $user): array
    {
        return $this->locked($user, function (?OutlookConnection $connection) use ($user): array {
            if ($connection === null || !$this->graph->enabled()) {
                throw new ConflictHttpException('Connect Outlook to continue');
            }
            $cipher = base64_decode($connection->credentials(), true);
            if ($cipher === false || \strlen($cipher) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
                throw new \UnexpectedValueException('Invalid Outlook credentials');
            }
            $plaintext = sodium_crypto_secretbox_open(substr($cipher, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($cipher, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key($user));
            $tokens = $plaintext === false ? null : json_decode($plaintext, true, flags: JSON_THROW_ON_ERROR);
            if (!\is_array($tokens) || !\is_string($tokens['access'] ?? null) || !\is_string($tokens['refresh'] ?? null) || !\is_int($tokens['expires'] ?? null)) {
                throw new \UnexpectedValueException('Invalid Outlook credentials');
            }
            $access = $tokens['access'];
            if ($tokens['expires'] <= time() + 90) {
                $tokens = $this->graph->token(['grant_type' => 'refresh_token', 'refresh_token' => $tokens['refresh']]);
                $access = $tokens['access'];
                $connection->renew($this->seal($user, $tokens));
                $this->em->flush();
            }

            return [$connection, $access];
        });
    }

    /**
     * Lock the existing user even when no connection exists. Read the current grant and
     * mappings after acquiring the lock, so disconnect, renewal and recording cannot race.
     *
     * @template T
     * @param callable(?OutlookConnection): T $action
     * @return T
     */
    public function locked(User $user, callable $action): mixed
    {
        return $this->em->getConnection()->transactional(function () use ($user, $action) {
            $this->em->getConnection()->fetchOne('SELECT id FROM kimai2_users WHERE id = ? FOR UPDATE', [$user->getId()]);
            $connection = $this->em->createQuery('SELECT c FROM App\Entity\OutlookConnection c WHERE c.user = :user')
                ->setParameter('user', $user)->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();
            \assert($connection === null || $connection instanceof OutlookConnection);

            return $action($connection);
        });
    }

    private function key(User $user): string
    {
        return hash_hkdf('sha256', $this->secret, SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'kimai:outlook:' . $user->getId());
    }

    /** @param array{access: string, refresh: string, expires: int} $tokens */
    private function seal(User $user, array $tokens): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox(json_encode($tokens, JSON_THROW_ON_ERROR), $nonce, $this->key($user)));
    }
}
