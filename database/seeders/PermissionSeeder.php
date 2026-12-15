<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        DB::table('permissions')->insert([
            // Effectif : 0
            // Sapeurs : 100
            // Intervention : 200
            // Exercices & séances : 300
            // Fiche travail : 400
            // Cours : 500
            // Matériel personnel : 600
            // Organisation : 700
            // Absences : 750
            // Comptabilité : 800
            // Facturation : 850
            // Contrôles médicaux : 900
            // SMS : 1100
            // Utilisateur : 1000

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
        ]);

        // domaine_id n'est pas renseigné dans le tableau ci-dessus : sur une installation
        // neuve, les migrations (dont le backfill domaine_id) s'exécutent avant les
        // seeders, donc avant que ces lignes n'existent. On reproduit ici le même backfill
        // qu'en migration pour qu'une base fraîchement seedée reste cohérente.
        $sisDomaineId = DB::table('domaines')->where('code', 'sis')->value('id');
        DB::table('permissions')
            ->whereNotIn('api_key', ['utilisateur.config', 'utilisateur.lecture', 'utilisateur.modification'])
            ->update(['domaine_id' => $sisDomaineId]);
    }
}
