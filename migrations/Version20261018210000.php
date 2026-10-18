<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration pour ajouter les index de performance manquants et normaliser les index FK.
 */
final class Version20261018210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ajout des index de performance sur message, user, reminder, reaction, channel et invitation';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_message_moderation_status ON message (moderation_status)');
        $this->addSql('CREATE INDEX IF NOT EXISTS idx_user_email_verification_token ON "user" (email_verification_token)');

        $this->addSql(<<<'SQL'
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_b6bd307f14399779') THEN
        ALTER INDEX idx_b6bd307f14399779 RENAME TO idx_message_parent_message_id;
    ELSIF NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_message_parent_message_id') THEN
        CREATE INDEX idx_message_parent_message_id ON message (parent_message_id);
    END IF;

    IF EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_a4d707f7a76ed395') THEN
        ALTER INDEX idx_a4d707f7a76ed395 RENAME TO idx_reaction_user_id;
    ELSIF NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_reaction_user_id') THEN
        CREATE INDEX idx_reaction_user_id ON reaction (user_id);
    END IF;

    IF EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_4b399ce6a76ed395') THEN
        ALTER INDEX idx_4b399ce6a76ed395 RENAME TO idx_reminder_user_id;
    ELSIF NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_reminder_user_id') THEN
        CREATE INDEX idx_reminder_user_id ON reminder (user_id);
    END IF;

    IF EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_a2f98e4782d40a1f') THEN
        ALTER INDEX idx_a2f98e4782d40a1f RENAME TO idx_channel_workspace_id;
    ELSIF NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_channel_workspace_id') THEN
        CREATE INDEX idx_channel_workspace_id ON channel (workspace_id);
    END IF;

    IF EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_f11d61a27a512022') THEN
        ALTER INDEX idx_f11d61a27a512022 RENAME TO idx_invitation_invitee_id;
    ELSIF NOT EXISTS (SELECT 1 FROM pg_indexes WHERE indexname = 'idx_invitation_invitee_id') THEN
        CREATE INDEX idx_invitation_invitee_id ON invitation (invitee_id);
    END IF;
END $$;
SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX IF EXISTS idx_message_moderation_status');
        $this->addSql('DROP INDEX IF EXISTS idx_user_email_verification_token');
    }
}
