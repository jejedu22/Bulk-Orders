<?php

namespace App\Tests\Entity;

use App\Entity\JourDistrib;
use PHPUnit\Framework\TestCase;

/**
 * Fin des commandes : le jour de la date limite à 23 h 59, inclus.
 */
class JourDistribTest extends TestCase
{
    private function jour(string $date, bool $closed = false): JourDistrib
    {
        $jour = new JourDistrib();
        $jour->setDate(new \DateTime($date));
        $jour->setClosed($closed);

        return $jour;
    }

    public function testOrdersCloseAtTheEndOfTheDeadlineDay(): void
    {
        $jour = $this->jour('2026-12-10');

        $this->assertEquals(new \DateTimeImmutable('2026-12-10 23:59:59'), $jour->getFinCommandes());
        $this->assertTrue($jour->isCommandesOuvertes(new \DateTimeImmutable('2026-12-09 12:00')));
        $this->assertTrue($jour->isCommandesOuvertes(new \DateTimeImmutable('2026-12-10 00:00')));
        $this->assertTrue($jour->isCommandesOuvertes(new \DateTimeImmutable('2026-12-10 23:59:59')));
        $this->assertFalse($jour->isCommandesOuvertes(new \DateTimeImmutable('2026-12-11 00:00:00')));
    }

    public function testClosedSaleRefusesOrdersWhateverTheDate(): void
    {
        $this->assertFalse($this->jour('2026-12-10', true)->isCommandesOuvertes(new \DateTimeImmutable('2026-12-01')));
    }

    public function testSaleWithoutDateRefusesOrders(): void
    {
        $this->assertNull((new JourDistrib())->getFinCommandes());
        $this->assertFalse((new JourDistrib())->isCommandesOuvertes());
    }
}
