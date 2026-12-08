<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Test « Équilibre de Vie » (08/12/2026, accord du fondateur) : les 8 domaines laissent place aux sept cercles du
 * livre (chapitre 10) : Dieu, Moi, Famille, Amis, Société, Travail, Ministère. Les anciens résultats restent lisibles
 * (SelfAssessmentProfiles::EQUILIBRE_HUIT_DOMAINES) ; seules les questions du site changent.
 */
final class Version20261208150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Équilibre de Vie : les sept cercles remplacent les 8 domaines';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("DELETE a FROM personality_answer a INNER JOIN personality_question q ON a.question_id = q.id WHERE q.test_type = 'EQUILIBRE'");
        $this->addSql("DELETE FROM personality_question WHERE test_type = 'EQUILIBRE'");
        $this->addSql("INSERT INTO personality_question (test_type, category, question, sort_order, created_at, updated_at) VALUES ('EQUILIBRE', 'dieu', 'Sur une échelle de 1 à 10, comment évaluez-vous votre relation avec Dieu : la prière, la Parole, le culte avec votre Église ?', 1, NOW(), NOW())");
        $this->addSql("INSERT INTO personality_question (test_type, category, question, sort_order, created_at, updated_at) VALUES ('EQUILIBRE', 'moi', 'Sur une échelle de 1 à 10, comment allez-vous, vous-même : votre corps, vos émotions, votre esprit, votre repos et vos loisirs ?', 2, NOW(), NOW())");
        $this->addSql("INSERT INTO personality_question (test_type, category, question, sort_order, created_at, updated_at) VALUES ('EQUILIBRE', 'famille', 'Sur une échelle de 1 à 10, quel est votre niveau d''épanouissement dans votre famille : ceux qui vivent sous votre toit, vos parents, vos frères et sœurs ?', 3, NOW(), NOW())");
        $this->addSql("INSERT INTO personality_question (test_type, category, question, sort_order, created_at, updated_at) VALUES ('EQUILIBRE', 'amis', 'Sur une échelle de 1 à 10, quelle est la qualité de vos amitiés : les personnes que vous choisissez et qui vous choisissent ?', 4, NOW(), NOW())");
        $this->addSql("INSERT INTO personality_question (test_type, category, question, sort_order, created_at, updated_at) VALUES ('EQUILIBRE', 'societe', 'Sur une échelle de 1 à 10, dans quelle mesure prenez-vous part à la vie de votre quartier et de votre pays ?', 5, NOW(), NOW())");
        $this->addSql("INSERT INTO personality_question (test_type, category, question, sort_order, created_at, updated_at) VALUES ('EQUILIBRE', 'travail', 'Sur une échelle de 1 à 10, quel est votre niveau d''accomplissement dans votre métier, vos études ou votre entreprise ?', 6, NOW(), NOW())");
        $this->addSql("INSERT INTO personality_question (test_type, category, question, sort_order, created_at, updated_at) VALUES ('EQUILIBRE', 'ministere', 'Sur une échelle de 1 à 10, dans quelle mesure servez-vous les autres, dans votre Église ou ailleurs ?', 7, NOW(), NOW())");
        for ($n = 1; $n <= 10; ++$n) {
            $this->addSql("INSERT INTO personality_answer (question_id, text, value, sort_order) SELECT id, '$n', '$n', ".($n - 1)." FROM personality_question WHERE test_type = 'EQUILIBRE'");
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Les questions des 8 domaines se recréent avec app:seed:personality.');
    }
}
