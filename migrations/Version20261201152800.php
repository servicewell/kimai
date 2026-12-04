<?php

/*
 * This file is part of the Kimai time-tracking app.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace DoctrineMigrations;

use App\Doctrine\AbstractMigration;
use Doctrine\DBAL\Schema\Schema;

final class Version20261201152800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store personal Outlook connections and recorded meeting occurrences';
    }

    public function up(Schema $schema): void
    {
        $connection = $schema->createTable('kimai2_outlook_connection');
        $connection->addColumn('user_id', 'integer');
        $connection->addColumn('mailbox', 'string', ['length' => 64]);
        $connection->addColumn('credentials', 'text');
        $connection->addColumn('assignments', 'json');
        $connection->setPrimaryKey(['user_id']);
        $connection->addForeignKeyConstraint('kimai2_users', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);

        $record = $schema->createTable('kimai2_outlook_recording');
        $record->addColumn('user_id', 'integer');
        $record->addColumn('occurrence', 'string', ['length' => 64]);
        $record->addColumn('entry_id', 'integer');
        $record->setPrimaryKey(['user_id', 'occurrence']);
        $record->addUniqueIndex(['entry_id']);
        $record->addForeignKeyConstraint('kimai2_users', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
        $record->addForeignKeyConstraint('kimai2_timesheet', ['entry_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('kimai2_outlook_recording');
        $schema->dropTable('kimai2_outlook_connection');
    }
}
