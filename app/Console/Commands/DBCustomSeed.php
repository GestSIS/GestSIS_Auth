<?php

namespace App\Console\Commands;

use App\Models\Permission;
use App\Models\PermissionRole;
use App\Models\Role;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DBCustomSeed extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'db:seed-custom';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        printf("Seed Permissions\n");
        $permissions = [
            ['id' => 22, 'tri' => 50, 'nom' => 'Effectif', 'description' => 'Consulter l\'effectif et le trombinoscope', 'api_key' => 'effectif.tout'],

            ['id' => 1, 'tri' => 100, 'nom' => 'Sapeur lecture', 'description' => 'Consulter les fiches des sapeurs', 'api_key' => 'sapeur.lecture'],
            ['id' => 2, 'tri' => 110, 'nom' => 'Sapeur modification', 'description' => 'Créer et modifier les fiches des sapeurs', 'api_key' => 'sapeur.modification'],
            ['id' => 12, 'tri' => 120, 'nom' => 'Config pour sapeur', 'description' => 'Paramétrer grades, fonctions et cours', 'api_key' => 'sapeur.config'],

            ['id' => 23, 'tri' => 200, 'nom' => 'Intervention lecture', 'description' => 'Consulter les interventions', 'api_key' => 'intervention.lecture'],
            ['id' => 4, 'tri' => 210, 'nom' => 'Intervention saisie', 'description' => 'Saisir les interventions', 'api_key' => 'intervention.modification'],
            ['id' => 5, 'tri' => 220, 'nom' => 'Intervention validation', 'description' => 'Valider les interventions saisies', 'api_key' => 'intervention.validation'],
            ['id' => 15, 'tri' => 230, 'nom' => 'Config pour intervention', 'description' => 'Paramétrer véhicules, missions et types', 'api_key' => 'intervention.config'],

            ['id' => 6, 'tri' => 300, 'nom' => 'Exercice modification', 'description' => 'Créer et modifier les exercices et les séances', 'api_key' => 'exercice.modification'],
            ['id' => 21, 'tri' => 310, 'nom' => 'Exercice lecture', 'description' => 'Consulter les exercices et les séances', 'api_key' => 'exercice.lecture'],
            ['id' => 7, 'tri' => 320, 'nom' => 'Exercice saisie des présences', 'description' => 'Saisir les présences aux exercices', 'api_key' => 'exercice.presence'],
            ['id' => 8, 'tri' => 330, 'nom' => 'Exercice validation', 'description' => 'Valider les exercices et leurs présences', 'api_key' => 'exercice.validation'],
            ['id' => 14, 'tri' => 340, 'nom' => 'Config pour exercice', 'description' => 'Paramétrer catégories et excuses', 'api_key' => 'exercice.config'],

            ['id' => 32, 'tri' => 400, 'nom' => 'Fiche travail lecture', 'description' => 'Consulter les fiches de travail', 'api_key' => 'fiche_travail.lecture'],
            ['id' => 33, 'tri' => 410, 'nom' => 'Fiche travail personnelle', 'description' => 'Saisir ses propres fiches de travail', 'api_key' => 'fiche_travail.saisie_perso'],
            ['id' => 34, 'tri' => 420, 'nom' => 'Fiche travail commune', 'description' => 'Saisir les fiches des autres sapeurs', 'api_key' => 'fiche_travail.saisie_commune'],
            ['id' => 35, 'tri' => 430, 'nom' => 'Fiche travail validation', 'description' => 'Valider les fiches de travail', 'api_key' => 'fiche_travail.validation'],
            ['id' => 36, 'tri' => 440, 'nom' => 'Fiche travail config', 'description' => 'Paramétrer les types de travaux et tarifs', 'api_key' => 'fiche_travail.config'],

            ['id' => 29, 'tri' => 500, 'nom' => 'Cours lecture', 'description' => 'Consulter les cours', 'api_key' => 'cours.lecture'],
            ['id' => 30, 'tri' => 510, 'nom' => 'Cours modification', 'description' => 'Inutilisée', 'api_key' => 'cours.modification'],
            ['id' => 31, 'tri' => 520, 'nom' => 'Cours config', 'description' => 'Inutilisée', 'api_key' => 'cours.config'],

            ['id' => 24, 'tri' => 600, 'nom' => 'Matériel lecture', 'description' => 'Consulter le matériel en stock et des sapeurs', 'api_key' => 'materiel.lecture'],
            ['id' => 25, 'tri' => 610, 'nom' => 'Matériel modification', 'description' => 'Créer et modifier le matériel', 'api_key' => 'materiel.modification'],
            ['id' => 47, 'tri' => 615, 'nom' => 'Matériel contrôle', 'description' => 'Exécuter les contrôles du matériel', 'api_key' => 'materiel.controle'],
            ['id' => 48, 'tri' => 616, 'nom' => 'Matériel inventaire', 'description' => 'Gérer les inventaires du matériel', 'api_key' => 'materiel.inventaire'],
            ['id' => 26, 'tri' => 620, 'nom' => 'Matériel config', 'description' => 'Paramétrer le module matériel', 'api_key' => 'materiel.config'],

            ['id' => 9, 'tri' => 700, 'nom' => 'Organisation modification', 'description' => 'Gérer les groupes et leurs membres', 'api_key' => 'organisation.modification'],

            ['id' => 37, 'tri' => 750, 'nom' => 'Absences lecture', 'description' => 'Consulter les absences', 'api_key' => 'absence.lecture'],
            ['id' => 38, 'tri' => 760, 'nom' => 'Absences modification', 'description' => 'Saisir et modifier les absences', 'api_key' => 'absence.modification'],
            ['id' => 39, 'tri' => 770, 'nom' => 'Absences config', 'description' => 'Paramétrer le module absences', 'api_key' => 'absence.config'],

            ['id' => 40, 'tri' => 800, 'nom' => 'Comptabilité lecture', 'description' => 'Consulter la comptabilité', 'api_key' => 'comptabilite.lecture'],
            ['id' => 3, 'tri' => 805, 'nom' => 'Comptabilité modification', 'description' => 'Saisir les imputations, frais et amendes', 'api_key' => 'comptabilite.modification'],
            ['id' => 16, 'tri' => 810, 'nom' => 'Config pour comptabilite', 'description' => 'Paramétrer et clôturer la comptabilité', 'api_key' => 'comptabilite.config'],

            ['id' => 49, 'tri' => 850, 'nom' => 'Facturation lecture', 'description' => 'Consulter les factures', 'api_key' => 'facture.lecture'],
            ['id' => 50, 'tri' => 855, 'nom' => 'Facturation modification', 'description' => 'Saisir les factures', 'api_key' => 'facture.modification'],
            ['id' => 51, 'tri' => 860, 'nom' => 'Config pour facturation', 'description' => 'Paramétrer les factures', 'api_key' => 'facture.config'],

            ['id' => 46, 'tri' => 900, 'nom' => 'Contrôle médical lecture', 'description' => 'Consulter les contrôles médicaux', 'api_key' => 'controle_medical.lecture'],
            ['id' => 10, 'tri' => 905, 'nom' => 'Contrôle médical modification', 'description' => 'Planifier et saisir les contrôles médicaux', 'api_key' => 'controle_medical.modification'],
            ['id' => 17, 'tri' => 910, 'nom' => 'Config pour contrôle medical', 'description' => 'Paramétrer médecins et types de contrôles', 'api_key' => 'controle_medical.config'],

            ['id' => 18, 'tri' => 1010, 'nom' => 'Config pour utilisateur', 'description' => 'Gérer les rôles et leurs permissions', 'api_key' => 'utilisateur.config'],
            ['id' => 19, 'tri' => 1010, 'nom' => 'Config générale', 'description' => 'Modifier les informations du SIS', 'api_key' => 'sis.config'],
            ['id' => 45, 'tri' => 1000, 'nom' => 'Utilisateur lecture', 'description' => 'Consulter les utilisateurs et leurs rôles', 'api_key' => 'utilisateur.lecture'],
            ['id' => 11, 'tri' => 1005, 'nom' => 'Utilisateur modification', 'description' => 'Attribuer les rôles aux utilisateurs', 'api_key' => 'utilisateur.modification'],

            ['id' => 44, 'tri' => 1100, 'nom' => 'SMS lecture', 'description' => 'Consulter les SMS envoyés', 'api_key' => 'sms.lecture'],
            ['id' => 27, 'tri' => 1110, 'nom' => 'SMS envoie', 'description' => 'Envoyer des SMS aux sapeurs', 'api_key' => 'sms.envoie'],
            ['id' => 28, 'tri' => 1120, 'nom' => 'SMS config', 'description' => 'Paramétrer le compte aspsms', 'api_key' => 'sms.config'],

            ['id' => 41, 'tri' => 1200, 'nom' => 'RTA lecture', 'description' => 'Consulter les données RTA', 'api_key' => 'rta.lecture'],
            ['id' => 42, 'tri' => 1210, 'nom' => 'RTA modification', 'description' => 'Envoyer les références au RTA', 'api_key' => 'rta.modification'],
            ['id' => 43, 'tri' => 1230, 'nom' => 'RTA config', 'description' => 'Paramétrer le compte RTA', 'api_key' => 'rta.config'],
        ];

        // unguarded : `id` n'est pas fillable, sans cela une permission absente de la
        // base serait créée avec un id auto-incrémenté au lieu de l'id fixé ci-dessus
        // (dont dépendent les attributions aux rôles plus bas).
        Permission::unguarded(function () use ($permissions): void {
            foreach ($permissions as $p) {
                Permission::updateOrCreate(['id' => $p['id']], $p);
            }
        });

        $this->assignSisDomaineToNewPermissions();

        printf("Seed Permission facturation.lecture pour les rôles et jetons API comptabilite.lecture\n");
        $this->grantToHoldersOf(40, 49);
        printf("Seed Permission facturation.modification pour les rôles et jetons API comptabilite.modification\n");
        $this->grantToHoldersOf(3, 50);
        printf("Seed Permission facturation.config pour les rôles et jetons API comptabilite.config\n");
        $this->grantToHoldersOf(16, 51);

        printf("Migrating done\n");
        return 0;
    }

    /**
     * Attribue la permission $targetPermissionId à tous les rôles et jetons API qui ont
     * déjà la permission $sourcePermissionId. Idempotent : relancer la commande ne crée
     * pas de doublon.
     */
    private function grantToHoldersOf(int $sourcePermissionId, int $targetPermissionId): void
    {
        $roleIds = PermissionRole::where(['permission_id' => $sourcePermissionId])->get()->pluck('role_id');

        foreach (array_unique($roleIds->toArray()) as $roleId) {
            PermissionRole::firstOrCreate(['permission_id' => $targetPermissionId, 'role_id' => $roleId]);
        }

        $apiTokenIds = DB::table('api_token_permissions')->where('permission_id', $sourcePermissionId)->pluck('api_token_id');

        foreach (array_unique($apiTokenIds->toArray()) as $apiTokenId) {
            DB::table('api_token_permissions')->insertOrIgnore([
                'api_token_id' => $apiTokenId,
                'permission_id' => $targetPermissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Rattache au domaine sis les permissions métier créées sans domaine (domaine_id
     * n'est pas renseigné par le updateOrCreate), comme le backfill de la migration
     * add_domaine_id_to_permissions_table. Sans cela, l'observer PermissionRole
     * laisserait attribuer la permission à un rôle de n'importe quel domaine.
     */
    private function assignSisDomaineToNewPermissions(): void
    {
        $sisDomaineId = DB::table('domaines')->where('code', 'sis')->value('id');

        DB::table('permissions')
            ->whereNull('domaine_id')
            ->whereNotIn('api_key', ['utilisateur.config', 'utilisateur.lecture', 'utilisateur.modification'])
            ->update(['domaine_id' => $sisDomaineId]);
    }
}
