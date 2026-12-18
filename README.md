# OUEGO — Gestion hebdomadaire

Application web de gestion des dépenses d'OUEGO, entreprise de transport de matériaux de construction. Elle couvre :

- le budget hebdomadaire et ses annexes (approvisionnement, bureau) ;
- la validation et le décaissement par le Directeur Général ;
- la saisie quotidienne des courses et des dépenses ;
- les recettes des camions et les soldes des chauffeurs ;
- la maintenance et les pannes ;
- le financement bancaire des véhicules ;
- la clôture avec report des reliquats, les bilans et le journal d'audit.

**Pile technique :** Laravel 12, Inertia 2, React 18 et Tailwind CSS 4.

## Prérequis

- PHP 8.2 ou plus récent, avec les extensions `pdo_sqlite` (ou `pdo_mysql`), `mbstring`, `fileinfo` et `intl`.
- Composer 2.
- Node.js 20 ou plus récent, avec npm.

## Installation rapide

```bash
composer run setup
php artisan serve
```

Ouvrez ensuite http://localhost:8000.

`composer run setup` enchaîne toutes les étapes de l'installation détaillée ci-dessous. Elle installe les dépendances, crée la base SQLite, joue les migrations et les données de démonstration, puis compile l'interface.

## Installation pas à pas

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed
php artisan storage:link
npm install
npm run build        # ou « npm run dev » pendant le développement
php artisan serve
```

En développement, `composer run dev` lance le serveur PHP et Vite ensemble.

## Démarrer à vide (saisie réelle)

```bash
php artisan migrate:fresh --seeder=StarterSeeder
```

Ce seeder crée seulement les 3 comptes ci-dessous, les marchandises, les types de frais et les jours fériés. La flotte, les clients, les carrières et les chantiers se saisissent dans **Référentiels**.

## Comptes de démonstration

Tous les comptes ont le mot de passe `ouego2026`.

| Profil | E-mail | Accès |
|---|---|---|
| Directeur Général | `dg@ouego.ci` | Tout : validation, décaissement, clôture, financement, paramètres, audit |
| Office Manager | `om@ouego.ci` | Budget, annexes, saisie, recettes, maintenance, préparation de la clôture |
| Utilisateur autorisé (comptable) | `comptable@ouego.ci` | Tableau de bord et bilans seulement |

Les données de démonstration comprennent :

- 12 semaines clôturées ;
- la semaine en cours, avec un décaissement partiel, une panne immobilisante, un justificatif manquant et une rubrique proposée ;
- la semaine suivante en brouillon ;
- des prêts bancaires, dont un en retard.

Changez ces mots de passe avant toute mise en service.

## Passer sur MySQL

Dans `.env`, mettez :

```
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ouego
DB_USERNAME=...
DB_PASSWORD=...
```

Puis lancez `php artisan migrate:fresh --seed`. Pour une base de production sans démonstration, lancez plutôt `php artisan migrate --seed --seeder=ReferenceSeeder`.

## Tests

```bash
composer test        # ou : php artisan test
```

Il y a trois fichiers de tests :

- **`tests/Unit/DomainRulesTest.php`** couvre les règles de calcul pures :
  - complément à décaisser et reliquats ;
  - objectif ajusté et taux de réalisation (cas de référence : 75,63 %) ;
  - coût réel d'une course et alerte de dépassement ;
  - forfaits d'approvisionnement ;
  - échéancier bancaire.
- **`tests/Feature/WeekLifecycleTest.php`** suit le cycle complet d'une semaine : brouillon, soumission, validation, décaissement, saisie, clôture et report. Il vérifie aussi la séparation des rôles et le blocage des courses sur un véhicule en panne.
- **`tests/Feature/LoanAndRevenueTest.php`** couvre les versements bancaires et la grille des recettes.

## Tâche planifiée

La commande `php artisan ouego:echeances` liste les mensualités bancaires en retard. Elle est programmée chaque jour à 8 h dans `routes/console.php`. Pour qu'elle s'exécute, ajoutez cette ligne dans le cron du serveur :

```
* * * * * cd /chemin/vers/ouego && php artisan schedule:run >> /dev/null 2>&1
```

## Organisation du code

| Dossier | Contenu |
|---|---|
| `app/Domain` | Règles de calcul pures, sans base de données : `BudgetMath`, `RevenueMath`, `TripCost`, `AllowanceRule`, `LoanSchedule` |
| `app/Services` | Logique métier : cycle de vie de la semaine, recettes, alertes, tableau de bord, bilans, paramètres datés |
| `app/Http/Controllers` | Un contrôleur par écran, avec des URL en français (`/budget`, `/journee`, `/financement`…) |
| `app/Models` | Modèles Eloquent, tous audités (trait `Auditable`) |
| `resources/js/Pages` | Les 15 écrans React |
| `resources/js/Components/ui.jsx` | Composants d'interface partagés |
| `database/seeders` | Référentiels et jeu de démonstration |

## Règles de gestion principales

- **Complément à décaisser** = montant validé − reliquat reporté, plancher à 0 (RG-11).
- **Fonds disponibles** = reliquat reporté + décaissements dont la réception est confirmée.
- **Reliquat d'une rubrique** = validé − dépensé. Il est reporté rubrique par rubrique à la clôture (RG-12).
- **Objectif ajusté d'un camion** = attendu ÷ 6 × coefficient du jour. Les coefficients sont T = 1, D = 0,5, P = 1, A = 0 et F = 0. Ils sont modifiables dans les paramètres.
- **Coût réel d'une course** = frais de route + carburant. Un carburant différent du forfait exige un motif (RG-06). Une alerte se déclenche au-delà de +20 % par rapport à l'estimation.
- **Forfait d'approvisionnement** d'un chauffeur « recette » : journée complète à partir de 3 voyages, demi-journée en dessous (RG-19).
- **Véhicule en panne immobilisante :** aucune course ne peut y être planifiée (RG-04).
- **Séparation des rôles :** la personne qui soumet un budget ne peut pas le valider. Seul le DG clôture ou rouvre une semaine, et la réouverture exige un motif tracé.
- **Paramètres datés :** chaque modification prend effet à une date choisie, sans changer les semaines déjà saisies.

## Fichiers déposés

Les justificatifs et les reçus bancaires sont stockés sur le disque `public`, dans `storage/app/public/justificatifs` et `storage/app/public/banque`. Ils sont servis via `/storage` grâce à la commande `php artisan storage:link`.
