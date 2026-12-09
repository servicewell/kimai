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

final class Version20261208093714 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store employee notes by calendar date';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('kimai2_day_notes');
        $table->addColumn('id', 'integer', ['autoincrement' => true]);
        $table->addColumn('user_id', 'integer');
        $table->addColumn('revision', 'string', ['length' => 32]);
        $table->addColumn('note_date', 'date_immutable');
        $table->addColumn('text', 'string', ['length' => 400]);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['user_id', 'note_date'], 'uniq_day_note_user_date');
        $table->addForeignKeyConstraint('kimai2_users', ['user_id'], ['id'], ['onDelete' => 'CASCADE']);
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('kimai2_day_notes');
    }
}
