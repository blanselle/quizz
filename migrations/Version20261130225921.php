<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261130225921 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Grade level of the quizzes and of their generations (existing rows are assigned CM2, the level of the first test lessons).';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE quiz ADD grade_level VARCHAR(10) DEFAULT \'cm2\' NOT NULL');
        $this->addSql('ALTER TABLE quiz ALTER grade_level DROP DEFAULT');
        $this->addSql('ALTER TABLE quiz_generation ADD grade_level VARCHAR(10) DEFAULT \'cm2\' NOT NULL');
        $this->addSql('ALTER TABLE quiz_generation ALTER grade_level DROP DEFAULT');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE quiz DROP grade_level');
        $this->addSql('ALTER TABLE quiz_generation DROP grade_level');
    }
}
