<?php

namespace App\Tests\Controller;

use App\Entity\Commande;
use App\Entity\JourDistrib;
use App\Tests\WebTestCase;

/**
 * Prise de commande par un utilisateur (DefaultController::index et ::new).
 */
class PasseCommandeTest extends WebTestCase
{
    public function testHomeListsOpenDistributionDays(): void
    {
        $farine = $this->createProduct('Farine');
        $jour = $this->createJourDistrib([$farine]);

        $this->login($this->createUser());
        $crawler = $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter(sprintf('a[href="/new/%d"]', $jour->getId())));
    }

    public function testPastDistributionDaysAreNotListed(): void
    {
        $this->createJourDistrib([$this->createProduct()], 0, false, false, '-10 days');

        $crawler = $this->client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('a[href^="/new/"]'));
    }

    public function testOrderFormDisplaysProductsOfTheDay(): void
    {
        $farine = $this->createProduct('Farine');
        $this->createProduct('Riz');
        $jour = $this->createJourDistrib([$farine]);

        $this->login($this->createUser());
        $this->client->request('GET', '/new/'.$jour->getId());

        $this->assertResponseIsSuccessful();
        $content = $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Farine', $content);
        $this->assertStringNotContainsString('Riz', $content);
    }

    public function testPlaceOrder(): void
    {
        $farine = $this->createProduct('Farine', 5);
        $riz = $this->createProduct('Riz', 2);
        $jour = $this->createJourDistrib([$farine, $riz], 100);
        $user = $this->createUser();

        $this->login($user);
        $this->submitOrder($jour, [[$farine->getId(), 2], [$riz->getId(), 3]], 'Merci !');

        $this->assertRedirectsTo('/commande/');
        $this->assertEmailCount(1);
        $email = $this->getMailerMessage(0);
        $this->assertEmailHeaderSame($email, 'To', 'user@example.com');
        $this->assertEmailHtmlBodyContains($email, 'Votre commande est enregistrée.');
        $this->assertEmailHtmlBodyContains($email, 'Farine');

        /** @var Commande[] $commandes */
        $commandes = $this->em()->getRepository(Commande::class)->findAll();
        $this->assertCount(1, $commandes);
        $commande = $commandes[0];
        $this->assertSame($user->getId(), $commande->getUser()->getId());
        $this->assertSame('Merci !', $commande->getCommentaire());
        $this->assertFalse($commande->getConfirmed());
        $this->assertFalse($commande->getLivree());
        $this->assertCount(2, $commande->getLigneCommandes());
        // Poids commandé : 2 x 5 kg + 3 x 2 kg
        $this->assertEquals(16, $commande->getJourDistrib()->getPoidRestant());

        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-success', 'Votre commande est enregistrée.');
    }

    public function testOrderOnUnlimitedDay(): void
    {
        $farine = $this->createProduct('Farine', 5);
        // total = 0 : pas de limite de poids
        $jour = $this->createJourDistrib([$farine], 0);

        $this->login($this->createUser());
        $this->submitOrder($jour, [[$farine->getId(), 50]]);

        $this->assertRedirectsTo('/commande/');
        $this->assertEquals(250, $this->reload(JourDistrib::class, $jour->getId())->getPoidRestant());
    }

    public function testOrderExceedingRemainingWeightIsRefused(): void
    {
        $farine = $this->createProduct('Farine', 5);
        $jour = $this->createJourDistrib([$farine], 20);

        $this->login($this->createUser());
        $this->submitOrder($jour, [[$farine->getId(), 5]]);

        $this->assertRedirectsTo('/');
        $this->assertCount(0, $this->em()->getRepository(Commande::class)->findAll());
        $this->assertEmailCount(0);
        $this->client->followRedirect();
        $this->assertSelectorExists('.alert-warning');
    }

    public function testSecondOrderOnLimitedDayIsRefused(): void
    {
        $farine = $this->createProduct('Farine', 5);
        $jour = $this->createJourDistrib([$farine], 0, true);
        $user = $this->createUser();
        $this->createCommande($user, $jour, [[$farine, 1]]);

        $this->login($user);
        $this->submitOrder($jour, [[$farine->getId(), 1]]);

        $this->assertRedirectsTo('/');
        $this->assertCount(1, $this->em()->getRepository(Commande::class)->findAll());
    }

    public function testSecondOrderOnUnlimitedDayIsAccepted(): void
    {
        $farine = $this->createProduct('Farine', 5);
        $jour = $this->createJourDistrib([$farine], 0, false);
        $user = $this->createUser();
        $this->createCommande($user, $jour, [[$farine, 1]]);

        $this->login($user);
        $this->submitOrder($jour, [[$farine->getId(), 1]]);

        $this->assertRedirectsTo('/commande/');
        $this->assertCount(2, $this->em()->getRepository(Commande::class)->findAll());
    }

    public function testClosedDayRefusesOrders(): void
    {
        $jour = $this->createJourDistrib([$this->createProduct()], 0, false, true);

        $this->login($this->createUser());
        $this->client->request('GET', '/new/'.$jour->getId());

        $this->assertRedirectsTo('/');
        $this->client->followRedirect();
        $this->assertSelectorExists('.alert-warning');
    }

    public function testOrdersAreAcceptedOnTheDeadlineDay(): void
    {
        // Date limite aujourd'hui : commandes possibles jusqu'à 23 h 59
        $farine = $this->createProduct('Farine', 5);
        $jour = $this->createJourDistrib([$farine], 0, false, false, 'today');

        $this->login($this->createUser());
        $crawler = $this->client->request('GET', '/');
        $this->assertCount(1, $crawler->filter(sprintf('a[href="/new/%d"]', $jour->getId())));
        $this->assertStringContainsString('à 23 h 59', $crawler->filter('.tile-title')->text());

        $this->submitOrder($jour, [[$farine->getId(), 1]]);

        $this->assertRedirectsTo('/commande/');
        $this->assertCount(1, $this->em()->getRepository(Commande::class)->findAll());
    }

    public function testOrdersAreRefusedAfterTheDeadlineDay(): void
    {
        // Date limite hier : la vente n'est plus proposée
        $farine = $this->createProduct('Farine', 5);
        $jour = $this->createJourDistrib([$farine], 0, false, false, '-1 day');

        $this->login($this->createUser());
        $crawler = $this->client->request('GET', '/');
        $this->assertCount(0, $crawler->filter('a[href^="/new/"]'));

        // Refus côté serveur aussi, même en appelant la page directement
        $this->client->request('GET', '/new/'.$jour->getId());
        $this->assertRedirectsTo('/');

        $this->client->request('POST', '/new/'.$jour->getId(), [
            'commande' => [
                'jourDistrib' => $jour->getId(),
                'ligneCommandes' => [['product' => $farine->getId(), 'quantite' => 1, 'livree' => 0]],
                'livree' => 0,
                'confirmed' => 0,
            ],
        ]);
        $this->assertRedirectsTo('/');
        $this->assertCount(0, $this->em()->getRepository(Commande::class)->findAll());
    }

    private function jourAvecPlafond(?float $montant, ?float $poids, array $products): JourDistrib
    {
        $jour = $this->createJourDistrib($products);
        $jour->setMaxMontantParAdherent($montant);
        $jour->setMaxPoidsParAdherent($poids);
        $this->em()->flush();

        return $jour;
    }

    /** Espaces insécables des montants formatés (« 900,00 € ») remplacées par des espaces. */
    private static function espaces(string $texte): string
    {
        return str_replace(["\u{202F}", "\u{00A0}"], ' ', $texte);
    }

    private function nbCommandes(): int
    {
        return \count($this->em()->getRepository(Commande::class)->findAll());
    }

    public function testAmountLimitPerMemberAddsUpAllOrdersOfTheSale(): void
    {
        // Exemple : 900 € par adhérent
        $vin = $this->createProduct('Vin', 1, 300);
        $huile = $this->createProduct('Huile', 1, 150);
        $jour = $this->jourAvecPlafond(900, null, [$vin, $huile]);

        $this->login($this->createUser());
        $this->submitOrder($jour, [[$vin->getId(), 2]]);
        $this->assertRedirectsTo('/commande/');

        // 600 € déjà commandés : 2 × 300 € de plus ferait 1 200 €
        $this->submitOrder($jour, [[$vin->getId(), 2]]);
        $this->assertRedirectsTo('/new/'.$jour->getId());
        $this->assertSame(1, $this->nbCommandes());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-warning', 'limitée à 900,00 € par adhérent');
        $this->assertSelectorTextContains('.alert-warning', 'encore commander pour 300,00 €');

        // Exactement le plafond : accepté
        $this->submitOrder($jour, [[$huile->getId(), 2]]);
        $this->assertRedirectsTo('/commande/');
        $this->assertSame(2, $this->nbCommandes());
    }

    public function testWeightLimitPerMember(): void
    {
        $farine = $this->createProduct('Farine', 5, 10);
        $jour = $this->jourAvecPlafond(null, 12, [$farine]);

        $this->login($this->createUser());
        $this->submitOrder($jour, [[$farine->getId(), 3]]);

        $this->assertRedirectsTo('/new/'.$jour->getId());
        $this->assertSame(0, $this->nbCommandes());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-warning', 'limitée à 12 kg par adhérent');

        $this->submitOrder($jour, [[$farine->getId(), 2]]);
        $this->assertRedirectsTo('/commande/');
        $this->assertSame(1, $this->nbCommandes());
    }

    public function testLimitIsPerMember(): void
    {
        $vin = $this->createProduct('Vin', 1, 300);
        $jour = $this->jourAvecPlafond(900, null, [$vin]);
        $this->createCommande($this->createUser('autre@example.com'), $jour, [[$vin, 3]]);

        // Un autre adhérent a déjà atteint 900 € : cela ne compte pas pour celui-ci
        $this->login($this->createUser());
        $this->submitOrder($jour, [[$vin->getId(), 3]]);

        $this->assertRedirectsTo('/commande/');
        $this->assertSame(2, $this->nbCommandes());
    }

    public function testRemainingAllowanceIsShown(): void
    {
        $vin = $this->createProduct('Vin', 1, 300);
        $jour = $this->jourAvecPlafond(900, 10, [$vin]);
        $user = $this->createUser();
        $this->createCommande($user, $jour, [[$vin, 1]]);

        $this->login($user);
        $crawler = $this->client->request('GET', '/');
        $this->assertStringContainsString('900,00 € et 10 kg maximum par adhérent', self::espaces($crawler->filter('.tile')->text()));

        $crawler = $this->client->request('GET', '/new/'.$jour->getId());
        $this->assertStringContainsString('600,00 € et 9 kg', self::espaces($crawler->filter('#plafond-adherent')->text()));
        $form = $crawler->filter('#order-form');
        $this->assertEquals(600, $form->attr('data-max-amount'));
        $this->assertEquals(9, $form->attr('data-max-weight'));
    }

    public function testSaleIsNoLongerOfferedOnceTheLimitIsReached(): void
    {
        $vin = $this->createProduct('Vin', 1, 300);
        $jour = $this->jourAvecPlafond(900, null, [$vin]);
        $user = $this->createUser();
        $this->createCommande($user, $jour, [[$vin, 3]]);

        $this->login($user);
        $crawler = $this->client->request('GET', '/');

        $this->assertCount(0, $crawler->filter(sprintf('a[href="/new/%d"]', $jour->getId())));
        $this->assertSelectorTextContains('.tile-foot', 'Plafond par adhérent atteint');
    }

    public function testTotalWeightOfTheSaleStillAppliesUnderTheMemberLimit(): void
    {
        // Vente de 20 kg au total, dont 15 kg déjà commandés ; plafond de 50 kg par adhérent
        $farine = $this->createProduct('Farine', 5, 10);
        $jour = $this->createJourDistrib([$farine], 20);
        $jour->setMaxPoidsParAdherent(50);
        $this->em()->flush();
        $this->createCommande($this->createUser('autre@example.com'), $jour, [[$farine, 3]]);

        // 10 kg : sous le plafond de l'adhérent, mais au-delà des 5 kg restants de la vente
        $this->login($this->createUser());
        $this->submitOrder($jour, [[$farine->getId(), 2]]);

        $this->assertRedirectsTo('/');
        $this->assertSame(1, $this->nbCommandes());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-warning', 'limite de poids disponible');
    }

    public function testNoLimitByDefault(): void
    {
        $vin = $this->createProduct('Vin', 1, 300);
        $jour = $this->createJourDistrib([$vin]);

        $this->login($this->createUser());
        $crawler = $this->client->request('GET', '/new/'.$jour->getId());
        $this->assertCount(0, $crawler->filter('#plafond-adherent'));
        $this->assertSame('', $crawler->filter('#order-form')->attr('data-max-amount'));

        $this->submitOrder($jour, [[$vin->getId(), 10]]);
        $this->assertRedirectsTo('/commande/');
    }

    public function testUnknownDistributionDayReturns404(): void
    {
        $this->login($this->createUser());

        $this->client->request('GET', '/new/999');

        $this->assertResponseStatusCodeSame(404);
    }

    public function testOrderIsSavedEvenIfEmailCannotBeSent(): void
    {
        // Aucun expéditeur : ni MAILER_FROM ni e-mail de contact
        $this->em()->getConnection()->update('settings', ['value' => ''], ['name' => 'contact_email']);
        $farine = $this->createProduct('Farine', 5);
        $jour = $this->createJourDistrib([$farine]);

        $this->login($this->createUser());
        $this->submitOrder($jour, [[$farine->getId(), 1]]);

        $this->assertRedirectsTo('/commande/');
        $this->assertCount(1, $this->em()->getRepository(Commande::class)->findAll());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-warning', 'user@example.com');
    }

    /**
     * Soumet le formulaire de commande comme le fait le navigateur (les lignes
     * sont ajoutées en JavaScript à partir du prototype de la collection).
     *
     * @param array<array{0: int, 1: int}> $lignes [id produit, quantité]
     */
    private function submitOrder(JourDistrib $jour, array $lignes, string $commentaire = ''): void
    {
        $crawler = $this->client->request('GET', '/new/'.$jour->getId());
        $this->assertResponseIsSuccessful();
        $token = $crawler->filter('input[name="commande[_token]"]')->attr('value');

        $ligneCommandes = [];
        foreach ($lignes as [$productId, $quantite]) {
            $ligneCommandes[] = ['product' => $productId, 'quantite' => $quantite, 'livree' => 0];
        }

        $this->client->request('POST', '/new/'.$jour->getId(), [
            'commande' => [
                'jourDistrib' => $jour->getId(),
                'ligneCommandes' => $ligneCommandes,
                'commentaire' => $commentaire,
                'livree' => 0,
                'confirmed' => 0,
                '_token' => $token,
            ],
        ]);
    }
}
