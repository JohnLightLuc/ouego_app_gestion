<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Driver;
use App\Models\FeeType;
use App\Models\Goods;
use App\Models\Holiday;
use App\Models\Quarry;
use App\Models\RouteTemplate;
use App\Models\Site;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * Comptes et référentiels de départ. Les noms, immatriculations et numéros sont fictifs : remplacez-les par les vôtres.
 */
class ReferenceSeeder extends Seeder
{
    public function run(): void
    {
        Audit::withoutAuditing(function () {
            $this->users();
            $this->fleet();
            $this->catalog();
            $this->places();
            $this->holidays();
        });
    }

    protected function users(): void
    {
        User::create(['name' => 'Aka Kouadio', 'email' => 'dg@ouego.ci', 'role' => 'dg', 'password' => 'ouego2026']);
        User::create(['name' => 'Mariam Coulibaly', 'email' => 'om@ouego.ci', 'role' => 'om', 'password' => 'ouego2026']);
        User::create(['name' => 'Yao Serge', 'email' => 'comptable@ouego.ci', 'role' => 'om', 'modules' => ['bilans', 'kpi'], 'password' => 'ouego2026']);
    }

    protected function fleet(): void
    {
        $today = CarbonImmutable::today();
        $drivers = [];
        foreach ([
            ['Koffi Yao', '07 08 45 12 30', 'CI-0458812', '2028-03-12', 'recette'],
            ['Brou Konan', '05 44 21 87 09', 'CI-0391245', '2027-09-30', 'recette'],
            ['Traoré Seydou', '07 59 33 02 18', 'CI-0512098', '2027-06-18', 'recette'],
            ['Kouassi Jean', '01 02 77 64 51', 'CI-0478133', '2028-02-02', 'recette'],
            ['Diabaté Moussa', '07 87 12 90 44', 'CI-0433507', '2027-11-25', 'recette'],
            ['Ouattara Ibrahim', '05 06 38 71 22', 'CI-0502774', '2028-07-14', 'recette'],
            ['N’Guessan Paul', '07 48 90 13 65', 'CI-0420916', '2027-04-08', 'recette'],
            ['Bamba Lassina', '01 53 26 48 07', 'CI-0377651', $today->addDays(15)->toDateString(), 'recette'],
            ['Doumbia Adama', '07 22 65 30 81', 'CI-0466320', '2029-01-19', 'appro'],
            ['Konaté Ali', '05 91 47 05 36', 'CI-0489012', '2027-10-27', 'appro'],
        ] as [$name, $phone, $license, $expires, $mode]) {
            $drivers[$name] = Driver::create(['name' => $name, 'phone' => $phone, 'license_no' => $license, 'license_expires_on' => $expires, 'pay_mode' => $mode]);
        }

        foreach ([
            ['3318 GH 01', '10 roues', '20 t', 'appro', null, 'Doumbia Adama', '2027-02-14', '2026-12-31'],
            ['6690 MN 01', '10 roues', '20 t', 'appro', null, 'Konaté Ali', $today->addDays(9)->toDateString(), '2027-06-30'],
            ['2451 KL 01', '6 roues', '12 t', 'recette', 900000, 'Koffi Yao', '2027-05-03', '2027-03-31'],
            ['5523 BC 01', '6 roues', '12 t', 'recette', 900000, 'Brou Konan', '2027-08-19', '2027-03-31'],
            ['4410 CD 01', '10 roues', '20 t', 'recette', 900000, 'Traoré Seydou', '2027-01-22', $today->subDays(4)->toDateString()],
            ['8807 AB 01', '6 roues', '12 t', 'recette', 900000, 'Kouassi Jean', '2027-07-07', '2027-03-31'],
            ['1196 GH 01', '10 roues', '20 t', 'recette', 900000, 'Diabaté Moussa', '2027-04-11', '2027-06-30'],
            ['7782 EF 01', '10 roues', '20 t', 'recette', 900000, 'Ouattara Ibrahim', '2027-09-25', '2027-06-30'],
            ['3054 JK 01', '12 roues', '25 t', 'recette', 900000, 'N’Guessan Paul', '2027-03-16', '2027-12-31'],
            ['9120 LM 01', '12 roues', '25 t', 'recette', 900000, 'Bamba Lassina', '2027-10-30', '2027-12-31'],
        ] as [$plate, $type, $capacity, $mode, $target, $driver, $inspection, $insurance]) {
            Vehicle::create([
                'plate' => $plate, 'type' => $type, 'capacity' => $capacity, 'mode' => $mode, 'weekly_target' => $target,
                'driver_id' => $drivers[$driver]->id, 'inspection_due_on' => $inspection, 'insurance_due_on' => $insurance,
            ]);
        }
        Vehicle::create(['plate' => '0712 PQ 01', 'type' => '6 roues', 'capacity' => '10 t', 'mode' => 'recette', 'status' => 'out_of_service', 'archived_at' => now()]);
    }

    /** Marchandises et types de frais : génériques, utiles même sans données de démonstration. */
    protected function catalog(): void
    {
        foreach ([['Sable fin', 'm³', 'sable'], ['Sable lavé', 'm³', 'sable'], ['Gravier 5/15', 'tonne', 'gravier'], ['Gravier 15/25', 'tonne', 'gravier'], ['Ciment', 'sac', 'ciment_fer'], ['Fer', 'barre', 'ciment_fer']] as [$label, $unit, $cat]) {
            Goods::create(['label' => $label, 'unit' => $unit, 'fuel_category' => $cat]);
        }

        FeeType::create(['label' => 'Péage', 'default_amount' => 2000]);
        FeeType::create(['label' => 'Pesage', 'default_amount' => 3000]);
        FeeType::create(['label' => 'Taxe carrière', 'default_amount' => 5000]);
        FeeType::create(['label' => 'Chargement']);
        FeeType::create(['label' => 'Autre']);
    }

    protected function places(): void
    {
        $songon = Quarry::create(['name' => 'Carrière de Songon', 'location' => 'Songon, route de Dabou', 'contact' => 'M. Kassi · 07 11 52 63 40', 'goods' => 'Gravier 5/15, Gravier 15/25']);
        $binger = Quarry::create(['name' => 'Carrière de Bingerville', 'location' => 'Bingerville', 'contact' => 'Mme Aka · 05 75 30 81 26', 'goods' => 'Sable fin, Sable lavé']);
        $vridi = Quarry::create(['name' => 'Dépôt cimenterie Vridi', 'location' => 'Vridi, zone portuaire', 'contact' => 'Service commercial', 'goods' => 'Ciment']);
        $yop = Quarry::create(['name' => 'Dépôt fer Yopougon', 'location' => 'Yopougon, zone industrielle', 'contact' => 'M. Diallo · 07 60 14 92 38', 'goods' => 'Fer']);

        $socobat = Client::create(['name' => 'SOCOBAT', 'type' => 'entreprise', 'phone' => '07 30 41 58 92', 'address' => 'Cocody Riviera 3']);
        $btp = Client::create(['name' => 'BTP Ivoire Construct', 'type' => 'entreprise', 'phone' => '05 66 20 47 13', 'address' => 'Plateau']);
        $kouame = Client::create(['name' => 'M. Kouamé Éric', 'type' => 'particulier', 'phone' => '07 94 03 25 60', 'address' => 'Cocody Angré']);
        $ouego = Client::create(['name' => 'OUEGO', 'type' => 'interne', 'address' => 'Bingerville']);

        $riviera = Site::create(['client_id' => $socobat->id, 'name' => 'Résidence Riviera 3', 'location' => 'Cocody Riviera 3', 'contact' => 'M. Yeo · 07 30 41 58 92']);
        $plateau = Site::create(['client_id' => $btp->id, 'name' => 'Immeuble Plateau', 'location' => 'Plateau, bd de la République', 'contact' => 'Mme Touré · 05 66 20 47 13']);
        $angre = Site::create(['client_id' => $kouame->id, 'name' => 'Villa Cocody Angré', 'location' => 'Cocody Angré 8e tranche', 'contact' => 'M. Kouamé']);
        $ouedam = Site::create(['client_id' => $ouego->id, 'name' => 'Chantier OUEDAM 4', 'location' => 'Bingerville', 'contact' => 'Chef de chantier']);
        Site::create(['client_id' => $socobat->id, 'name' => 'Entrepôt Yopougon', 'location' => 'Yopougon zone industrielle', 'status' => 'done']);

        $fees = fn (array $pairs) => array_map(fn ($p) => ['label' => $p[0], 'amount' => $p[1]], $pairs);
        RouteTemplate::create(['quarry_id' => $songon->id, 'site_id' => $riviera->id, 'fees' => $fees([['Péage', 2000], ['Pesage', 3000], ['Taxe carrière', 5000]])]);
        RouteTemplate::create(['quarry_id' => $songon->id, 'site_id' => $ouedam->id, 'fees' => $fees([['Péage', 2000], ['Taxe carrière', 5000]])]);
        RouteTemplate::create(['quarry_id' => $binger->id, 'site_id' => $angre->id, 'fees' => []]);
        RouteTemplate::create(['quarry_id' => $binger->id, 'site_id' => $riviera->id, 'fees' => $fees([['Péage', 1000], ['Taxe carrière', 5000]])]);
        RouteTemplate::create(['quarry_id' => $vridi->id, 'site_id' => $plateau->id, 'fees' => $fees([['Péage', 2000]])]);
        RouteTemplate::create(['quarry_id' => $yop->id, 'site_id' => $plateau->id, 'fees' => $fees([['Péage', 2000]])]);
    }

    /** Jours fériés à date fixe ou connue ; les fêtes religieuses à date variable s'ajoutent dans Paramètres. */
    protected function holidays(): void
    {
        foreach ([
            '2026-01-01' => 'Jour de l’An', '2026-04-06' => 'Lundi de Pâques', '2026-05-01' => 'Fête du Travail',
            '2026-05-14' => 'Ascension', '2026-05-25' => 'Lundi de Pentecôte', '2026-08-07' => 'Fête de l’Indépendance',
            '2026-08-15' => 'Assomption', '2026-11-01' => 'Toussaint', '2026-11-15' => 'Journée nationale de la paix',
            '2026-12-25' => 'Noël', '2027-01-01' => 'Jour de l’An',
        ] as $date => $label) {
            Holiday::create(['date' => $date, 'label' => $label]);
        }
    }
}
