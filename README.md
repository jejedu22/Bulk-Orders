# Bulk-Orders

Application Symfony 7.4 (LTS) de gestion de commandes groupées.

## Tests

Tests PHPUnit dans `tests/` : tests fonctionnels des parcours (connexion,
inscription, prise et annulation de commande, suivi, livraison, export,
administration, mot de passe oublié) et tests unitaires des services.
Chaque test part d'une base SQLite vide (`var/test.db`, schéma généré depuis
les entités) : aucun serveur MySQL n'est nécessaire.

Avec PHP 8.4 (ou plus récent) et les extensions `intl` et `pdo_sqlite` :

```bash
composer install
php vendor/bin/phpunit
```

Sans PHP 8.4 en local, via Docker (image avec `intl` et `pdo_sqlite`) :

```bash
docker run --rm -v "$PWD":/app -w /app chialab/php:8.4 php vendor/bin/phpunit
```

Les dépréciations (Symfony et Doctrine) déclenchées par le code de `src/`
sont listées en fin d'exécution sans faire échouer les tests ; les notices et
avertissements PHP, eux, les font échouer (`phpunit.xml.dist`).

## Déploiement Docker (derrière Traefik)

L'application est prévue pour tourner derrière le reverse proxy
[traefik](https://github.com/jejedu22/traefik), qui fournit le réseau Docker
externe `proxy`, la terminaison TLS (Let's Encrypt) et le middleware `default@file`.

Prérequis : Traefik démarré (`docker compose up -d` dans son dépôt) et le DNS
du domaine de l'application pointant vers le serveur.

```bash
cp .env.docker.example .env.docker   # puis renseigner les valeurs
docker compose --env-file .env.docker build --pull
docker compose --env-file .env.docker up -d
```

**Mises à jour** : toujours construire avec `--pull`. L'image de base
`php:8.4-apache` suit la dernière version de PHP 8.4 ; sans `--pull`, Docker
réutilise celle déjà présente sur le serveur et les correctifs de sécurité de
PHP ne sont pas appliqués. Vérifier la version en service :
`docker compose --env-file .env.docker exec app php -v`.

> Les variables de Compose sont dans `.env.docker` : le fichier `.env` est celui
> de Symfony, il ne doit pas contenir de secrets.

Services :

- `app` : PHP 8.4 + Apache, exposé uniquement via Traefik (`Host(APP_HOST)`, HTTPS).
- `db` : MySQL 8.4, sur un réseau interne non exposé.

Volumes : `db` (données MySQL), `uploads` (logo téléversé), `sessions`.

### Base de données

Au démarrage (`RUN_MIGRATIONS=1`, par défaut) :

- base vide : le schéma est créé depuis les entités et toutes les migrations
  sont marquées comme exécutées (l'historique ne rejoue pas depuis zéro) ;
- base existante : `doctrine:migrations:migrate`. Une table `migration_versions`
  au format de doctrine/migrations 2.x (versions `20201024132528`…) est
  convertie automatiquement au format 3.x (`DoctrineMigrations\Version…`),
  sans rejouer les migrations déjà passées.

Sauvegarde :

```bash
docker compose --env-file .env.docker exec -T db \
    sh -c 'mysqldump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' > dump.sql
```

Sauvegarde quotidienne (crontab) :

```bash
0 3 * * * cd /chemin/Bulk-Orders && docker compose --env-file .env.docker exec -T db sh -c 'mysqldump -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' | gzip > /backups/bulkorders-$(date +\%F).sql.gz
```

### Commandes utiles

```bash
docker compose --env-file .env.docker logs -f app
docker compose --env-file .env.docker exec -u www-data app php bin/console <commande>
```

### Rappels de distribution

Le service `scheduler` lance toutes les heures `app:distribution:rappels` : la
veille d'une distribution (à partir de 8 h), les clients reçoivent leur créneau
de retrait et les bénévoles leurs postes, une seule fois chacun. Les
administrateurs peuvent aussi les envoyer à la main depuis la page
« Créneaux et bénévoles » de la vente. Pour suivre ou tester :

```bash
docker compose --env-file .env.docker logs -f scheduler
docker compose --env-file .env.docker exec -u www-data app php bin/console app:distribution:rappels --force
```

### E-mails

Les e-mails (commande enregistrée, paiement reçu, mot de passe oublié) partent
via `MAILER_DSN` dans `.env.docker`. Après modification, recréer le conteneur :
`docker compose --env-file .env.docker up -d`.

Tester l'envoi (affiche l'erreur exacte du serveur SMTP en cas d'échec) :

```bash
docker compose --env-file .env.docker exec -u www-data app php bin/console app:mail:test vous@example.org
```

Exemples de `MAILER_DSN` :

- Gmail : `gmail+smtp://adresse%40gmail.com:MOTDEPASSEAPPLICATION@default`
  — un **mot de passe d'application** est obligatoire (compte Google →
  Sécurité → Validation en deux étapes → Mots de passe des applications),
  à saisir **sans les espaces** ;
- Infomaniak : `smtp://adresse%40domaine.fr:MOTDEPASSE@mail.infomaniak.com:587`
  — identifiant = adresse complète de la boîte ; avec la double
  authentification, utiliser un mot de passe d'application. L'expéditeur
  doit être cette boîte : renseigner `MAILER_FROM` avec la même adresse ;
- autre fournisseur : `smtp://utilisateur:motdepasse@smtp.example.org:587`.

Les caractères spéciaux de l'identifiant et du mot de passe doivent être
encodés (`@` → `%40`, `:` → `%3A`, `/` → `%2F`, `#` → `%23`, `%` → `%25`).

Si le fournisseur refuse un expéditeur différent du compte, renseigner
`MAILER_FROM` avec l'adresse du compte : l'e-mail de contact de la
configuration devient alors l'adresse de réponse.

Un échec d'envoi n'interrompt pas la commande : l'utilisateur est averti et
l'erreur apparaît dans `docker compose logs app`.

### Paiement en ligne (HelloAsso)

Le paiement en ligne des commandes par [HelloAsso](https://www.helloasso.com)
se configure dans **Paramètres → HelloAsso** :

- organisation : identifiant de l'association dans l'adresse de sa page
  HelloAsso (`helloasso.com/associations/mon-association`) ;
- identifiant client et clé secrète : espace HelloAsso de l'association →
  Mon compte → Intégrations et API (la clé secrète n'est jamais réaffichée ;
  laisser le champ vide pour la conserver, vider l'identifiant client pour
  désactiver le paiement en ligne) ;
- « Environnement de test » : paiements fictifs sur helloasso-sandbox.com,
  avec des identifiants créés sur ce site ;
- le bouton « Vérifier la connexion » contrôle les identifiants et l'accès à
  l'organisation, sans rien enregistrer.

Le règlement se fait en deux temps :

1. **Validation** : le client remet un chèque d'engagement, non encaissé ;
   l'administrateur clique sur « Valider » (Toutes les commandes) et le
   client reçoit l'e-mail de confirmation. Statut : « Validée ».
2. **Paiement définitif**, une fois les prix finaux saisis sur les produits :
   le bouton **Demander le paiement** de chaque vente (Toutes les commandes)
   envoie à chaque client non payé dont tous les prix sont connus le montant
   exact de sa commande, avec un lien **Payer en ligne** si HelloAsso est
   configuré (sinon l'e-mail invite à régler par chèque). Chaque client ne
   reçoit la demande qu'une fois ; les commandes dont un prix final manque
   sont signalées (« sans prix définitif ») et recevront la demande au
   prochain envoi. Statut : « Payée », automatiquement après un paiement en
   ligne (e-mail de reçu), ou par le bouton « Paiement reçu » pour un chèque.

Le paiement en ligne n'est proposé (page de la commande, historique, lien de
l'e-mail) qu'une fois les prix définitifs de tous les produits de la commande
connus, pour un montant d'au moins 1 €.

Pour que le paiement soit pris en compte même si le client ne revient pas sur
le site, renseigner dans HelloAsso (Intégrations et API → URL de callback)
l'adresse de notification affichée sur la page Paramètres → HelloAsso
(`https://APP_HOST/helloasso/notification`). Le statut d'un paiement est
toujours relu auprès de l'API HelloAsso : une notification ou une URL de
retour forgée ne confirme pas une commande.

### Newsletters (Mailjet)

Les administrateurs rédigent et envoient les newsletters depuis le menu
**Newsletters**. Elles partent par l'API Mailjet, configurée dans
**Paramètres → Mailjet** :

- clé API et clé secrète : Mailjet → Paramètres du compte → Gestion des
  clés API (la clé secrète n'est jamais réaffichée ; laisser le champ vide
  pour la conserver) ;
- expéditeur : adresse ou domaine **validé dans Mailjet** (sinon Mailjet
  refuse l'envoi). Vide : `MAILER_FROM`, sinon l'e-mail de contact ;
- le bouton « Vérifier la connexion » contrôle les clés et l'état de
  l'expéditeur auprès de Mailjet, sans rien enregistrer ;
- le bouton « M'envoyer un test » d'une newsletter l'envoie à
  l'administrateur connecté avant l'envoi à tous.

Sans configuration dans l'administration, les newsletters partent par la
variable `NEWSLETTER_MAILER_DSN` de `.env.docker` si elle est définie
(ex. `mailjet+api://CLE_PUBLIQUE:CLE_PRIVEE@default`).

Les newsletters peuvent cibler des **groupes** (bouton « Groupes » de la
page Newsletters) : l'administrateur crée les groupes et y place les
utilisateurs, depuis le groupe ou la fiche de l'utilisateur. Sans groupe
coché, une newsletter part à tous les abonnés ; sinon aux abonnés membres
d'au moins un des groupes (une seule fois chacun). Un groupe destinataire
d'une newsletter non envoyée ne peut pas être supprimé.

Une newsletter peut aussi être réservée aux **clients d'une vente** (champ
« Clients d'une vente ») : seuls les abonnés qui ont commandé sur cette vente
la reçoivent, en plus du filtre par groupes s'il y en a. Une vente visée par
une newsletter non envoyée ne peut pas être supprimée.

Le contenu se rédige avec l'éditeur **Jodit** (licence MIT, fichiers dans
`public/plugins/jodit`) : styles, polices, couleurs, tableaux, liens,
vidéos, code HTML. Les images insérées sont enregistrées dans
`public/uploads/newsletter` (PNG, JPEG, GIF ou WebP, 5 Mo maximum). Chaque
e-mail affiche en en-tête le logo de la configuration (joint à l'e-mail) sur
la couleur du thème.

Une newsletter peut avoir des **pièces jointes** (PDF, images, documents
Office ou LibreOffice, CSV, ZIP ; 5 Mo par fichier, 8 Mo en tout, limite de
Mailjet à 15 Mo par message). Elles sont enregistrées sous un nom aléatoire
dans `var/attachments/newsletter`, **hors du dossier public** : elles ne sont
téléchargeables que par les administrateurs, depuis la page de la newsletter.
Ce dossier est un volume Docker (`attachments`) : il doit être monté pour que
les fichiers survivent à la recréation du conteneur (un envoi est annulé si
une pièce jointe a disparu). Une case permet d'ajouter à la fin de l'e-mail un
bouton **Commander** : il ouvre directement la page de commande de la vente
choisie si elle est ouverte, sinon la liste des ventes du site.

Chaque envoi est conservé : la fiche d'un utilisateur liste les newsletters
qu'il a reçues (date, adresse utilisée, échec éventuel avec le message du
serveur d'envoi, envois de test), et la page d'une newsletter liste ses
destinataires, échecs en tête.

Tous les utilisateurs sont abonnés par défaut. Chaque newsletter contient un
lien de désinscription (et l'en-tête `List-Unsubscribe` pour le bouton
« Se désabonner » des messageries). Un administrateur peut aussi modifier
l'abonnement depuis la fiche de l'utilisateur. Les e-mails de commande ne
sont pas concernés et passent toujours par `MAILER_DSN`.

### Export des utilisateurs

Le bouton « Exporter (Excel) » de la page Utilisateurs télécharge un fichier
`.xlsx` : nom, prénom, e-mail, téléphone, rôle, abonnement à la newsletter,
groupes, nombre de commandes et date de la dernière commande (en-tête figé,
filtres, mise en page A4 paysage). L'extension PHP `zip` est requise (incluse
dans l'image Docker).

## Migration depuis l'ancienne installation (Apache + MySQL 5.7)

Deux règles :

- **importer le dump avant le premier démarrage de `app`**, sinon un schéma
  vide est créé ;
- Traefik prend les ports 80/443 : si l'ancien Apache est sur le même
  serveur, il faut l'arrêter au moment de la bascule.

### 1. Préparation (sans coupure)

```bash
# Traefik
git clone https://github.com/jejedu22/traefik.git && cd traefik
cp .env.example .env        # ACME_EMAIL, TRAEFIK_DASHBOARD_HOST, TRAEFIK_DASHBOARD_AUTH
# ne pas le démarrer tant que l'ancien Apache occupe 80/443

# Application
cd .. && git clone https://github.com/jejedu22/Bulk-Orders.git && cd Bulk-Orders
cp .env.docker.example .env.docker
```

Renseigner `.env.docker` :

- `APP_HOST` : le domaine actuel, tel que tapé dans le navigateur (avec `www.` le cas échéant) ;
- `APP_SECRET` : `openssl rand -hex 32` ;
- `MYSQL_*` : nouveaux mots de passe ;
- `MAILER_DSN` : repris de l'ancienne config (`.env.local` ou variables Apache),
  par ex. `gmail+smtp://USER:MOT_DE_PASSE_APPLICATION@default`.

Construire l'image et démarrer **uniquement** la base :

```bash
docker compose --env-file .env.docker build --pull
docker compose --env-file .env.docker up -d db
```

### 2. Répétition à blanc (recommandé)

Faire les étapes 3.b et 3.c avec un dump pris à chaud, pour valider l'import
dans MySQL 8.4 et l'état des migrations, puis repartir de zéro :

```bash
docker compose --env-file .env.docker down -v
docker compose --env-file .env.docker up -d db
```

### 3. Bascule (quelques minutes de coupure)

**a. Figer l'ancienne application** (page de maintenance ou arrêt du vhost)
pour qu'aucune commande n'arrive pendant l'export.

**b. Exporter la base et le logo** depuis l'ancienne installation :

```bash
mysqldump -u <user> -p --single-transaction --no-tablespaces \
    --default-character-set=utf8mb4 <base> > dump.sql
tar czf logo.tgz -C /chemin/ancienne/app/public/uploads logo
```

**c. Importer dans le nouveau MySQL** :

```bash
docker compose --env-file .env.docker exec -T db \
    sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' < dump.sql
```

Contrôler les migrations (table `migration_versions`, dernière version
attendue : `20210218223845`) :

```bash
docker compose --env-file .env.docker run --rm --no-deps -e RUN_MIGRATIONS=0 app \
    sh -c 'php bin/console doctrine:migrations:sync-metadata-storage -n && php bin/console doctrine:migrations:status'
```

(`sync-metadata-storage` convertit la table au format de doctrine/migrations 3,
comme le fait le démarrage de l'application.)

- `New Migrations: 0` : rien à faire ;
- sinon elles seront appliquées au démarrage. Vérifier qu'elles correspondent
  à des changements réellement absents de la base ; si le schéma est déjà à
  jour, les marquer comme exécutées :
  `php bin/console doctrine:migrations:version --add --all -n`
  (même commande `run --rm --no-deps -e RUN_MIGRATIONS=0 app` que ci-dessus).

**d. Arrêter l'ancien Apache** (s'il est sur le même serveur) **et démarrer
Traefik** :

```bash
sudo systemctl stop apache2 && sudo systemctl disable apache2
cd ../traefik && docker compose up -d
```

**e. DNS** : si le serveur change, faire pointer le domaine vers la nouvelle
IP (baisser le TTL la veille). Le certificat Let's Encrypt n'est délivré
qu'une fois le DNS en place.

**f. Démarrer l'application et restaurer le logo** :

```bash
cd ../Bulk-Orders
docker compose --env-file .env.docker up -d
tar xzf logo.tgz
docker compose --env-file .env.docker cp logo/. app:/var/www/html/public/uploads/logo/
docker compose --env-file .env.docker exec app chown -R www-data:www-data public/uploads
```

### 4. Vérifications

```bash
docker compose --env-file .env.docker logs app | tail -30   # « Already at the latest version »
docker logs traefik 2>&1 | grep -i acme                     # certificat obtenu
```

Dans le navigateur : HTTPS valide, connexion avec un compte existant,
commandes / produits / jours de distribution présents, logo affiché, exports,
envoi d'un mail (réinitialisation de mot de passe ou contact).
Les utilisateurs devront se reconnecter (sessions non migrées).

### 5. Retour arrière

Tant que l'ancienne base n'a pas été modifiée :

```bash
cd traefik && docker compose down
sudo systemctl enable --now apache2
```

(et remettre l'ancien DNS s'il a changé). Conserver l'ancienne installation
et `dump.sql` quelques semaines.

## Contribuer

Voir [CONTRIBUTING.md](CONTRIBUTING.md). Pour signaler une faille de sécurité : [SECURITY.md](SECURITY.md).

## Licence

Copyright © Jérôme Sourdin et contributeurs.

Ce programme est un logiciel libre : vous pouvez le redistribuer et/ou le modifier selon les termes de la [GNU General Public License](LICENSE) telle que publiée par la Free Software Foundation, version 3 de la licence ou (à votre choix) toute version ultérieure.

Il est distribué dans l'espoir qu'il sera utile, mais **sans aucune garantie** ; voir le fichier [LICENSE](LICENSE) pour plus de détails.
