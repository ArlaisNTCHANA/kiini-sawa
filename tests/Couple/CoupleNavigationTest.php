<?php

namespace App\Tests\Couple;

use App\Couple\Entity\PartnerView;
use App\Couple\Service\CoupleGameService;
use App\Couple\Service\CoupleNavigation;
use App\Couple\Service\CoupleService;
use App\Tests\Compte\AccountTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Le menu du couple ne signale que ce qui attend (relecture du 10/12/2026). */
class CoupleNavigationTest extends KernelTestCase
{
    use AccountTestTrait;

    private function activeCouple(): array
    {
        $couples = static::getContainer()->get(CoupleService::class);
        $a = $this->createUser(pro: true);
        $b = $this->createUser(pro: true);
        $couple = $couples->create($a, null);
        $couples->join($b, $couple, true);

        return [$couple, $a, $b];
    }

    private function hints(...$args): array
    {
        return static::getContainer()->get(CoupleNavigation::class)->hints(...$args);
    }

    /** À partir du 20, la revue du mois passe avant une partie de jeu en cours (une partie peut durer, la revue a une échéance). */
    public function testTheMonthlyReviewComesBeforeAGameInProgress(): void
    {
        self::bootKernel();
        [$couple, $a] = $this->activeCouple();
        $games = static::getContainer()->get(CoupleGameService::class);
        $games->start($couple, $a, array_key_first($games->decks()));

        $this->assertSame('couple.cadre.indice.jeu_en_cours', $this->hints($couple, $a, new \DateTimeImmutable('first day of this month 10:00'))['app_couple_salon']['code']);
        $this->assertSame('couple.cadre.indice.revue', $this->hints($couple, $a, (new \DateTimeImmutable('first day of this month 10:00'))->modify('+20 days'))['app_couple_salon']['code']);
    }

    /** « Vos regards sont prêts » : signalé une semaine, puis le menu se tait. */
    public function testReadyRegardsAreSignalledForAWeekOnly(): void
    {
        self::bootKernel();
        [$couple, $a, $b] = $this->activeCouple();
        $em = $this->em();
        foreach ([[$a, $b], [$b, $a]] as [$rater, $subject]) {
            $view = new PartnerView($couple, $rater, $subject);
            $view->complete([]);
            $em->persist($view);
        }
        $em->flush();

        $this->assertSame('couple.cadre.indice.regard_pret', $this->hints($couple, $a)['app_couple_report']['code'] ?? null);
        $this->assertArrayNotHasKey('app_couple_report', $this->hints($couple, $a, new \DateTimeImmutable('+8 days')));
    }
}
