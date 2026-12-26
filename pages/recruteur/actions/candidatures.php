<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| ACTIONS — CANDIDATURES RECRUTEUR
|--------------------------------------------------------------------------
| Ce fichier gère uniquement :
| - les requêtes AJAX du module Candidatures
| - les contrôles d'accès
| - les requêtes SQL
| - les réponses JSON
|
| La vue se trouve dans :
| pages/recruteur/views/candidatures.php
|--------------------------------------------------------------------------
*/

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode([
        'success' => false,
        'message' => 'Utilisateur introuvable.'
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


/*
|--------------------------------------------------------------------------
| CONSTANTES
|--------------------------------------------------------------------------
*/

const CDR_STATUTS = [
    'en_attente',
    'consultee',
    'en_etude',
    'preselection',
    'entretien',
    'test_technique',
    'negociation',
    'acceptee',
    'refusee',
    'retiree'
];

const CDR_STATUTS_ACTIFS = [
    'en_attente',
    'consultee',
    'en_etude',
    'preselection',
    'entretien',
    'test_technique',
    'negociation'
];

const CDR_STATUTS_EN_COURS = [
    'consultee',
    'en_etude',
    'preselection',
    'entretien',
    'test_technique',
    'negociation'
];

const CDR_STATUTS_TERMINAUX = [
    'acceptee',
    'refusee',
    'retiree'
];

const CDR_LABELS = [
    'en_attente'     => 'En attente',
    'consultee'      => 'Consultée',
    'en_etude'       => 'En étude',
    'preselection'   => 'Présélection',
    'entretien'      => 'Entretien',
    'test_technique' => 'Test technique',
    'negociation'    => 'Négociation',
    'acceptee'       => 'Acceptée',
    'refusee'        => 'Refusée',
    'retiree'        => 'Retirée',
];

const CDR_DOCUMENT_LABELS = [
    'cv'                    => 'CV',
    'diplome'               => 'Diplôme',
    'certificat_travail'    => 'Certificat de travail',
    'attestation_stage'     => 'Attestation de stage',
    'lettre_recommandation' => 'Lettre de recommandation',
    'carte_identite'        => "Carte d'identité",
    'autre'                 => 'Autre',
];


/*
|--------------------------------------------------------------------------
| RÉPONSE JSON
|--------------------------------------------------------------------------
*/

function jsonResponse(array $data, int $status = 200): void
{
    http_response_code($status);

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| ENTREPRISE DU RECRUTEUR
|--------------------------------------------------------------------------
*/

function getIdEntreprise(PDO $pdo, int $idUtilisateur): ?int
{
    $stmt = $pdo->prepare("
        SELECT id_entreprise
        FROM entreprises
        WHERE id_utilisateur = ?
        LIMIT 1
    ");

    $stmt->execute([$idUtilisateur]);

    $idEntreprise = $stmt->fetchColumn();

    return $idEntreprise !== false
        ? (int) $idEntreprise
        : null;
}


/*
|--------------------------------------------------------------------------
| TEMPS RELATIF
|--------------------------------------------------------------------------
*/

function timeAgoFr(?string $datetime): string
{
    if (!$datetime) {
        return '';
    }

    $timestamp = strtotime($datetime);

    if ($timestamp === false) {
        return '';
    }

    $difference = time() - $timestamp;

    if ($difference < 60) {
        return "À l'instant";
    }

    if ($difference < 3600) {
        return "Il y a " . floor($difference / 60) . " min";
    }

    if ($difference < 86400) {
        return "Il y a " . floor($difference / 3600) . " h";
    }

    if ($difference < 7 * 86400) {
        return "Il y a " . floor($difference / 86400) . " j";
    }

    return date('d/m/Y', $timestamp);
}


/*
|--------------------------------------------------------------------------
| URL FICHIER / PHOTO
|--------------------------------------------------------------------------
*/

function fileUrl(?string $path): ?string
{
    if (empty($path)) {
        return null;
    }

    return rtrim(BASE_URL, '/') . '/' . ltrim($path, '/');
}


/*
|--------------------------------------------------------------------------
| URL PHOTO PROFIL
|--------------------------------------------------------------------------
*/

function profilePhotoUrl(?string $path): string
{
    if (!empty($path)) {
        return fileUrl($path)
            ?? rtrim(BASE_URL, '/') . '/assets/images/default-avatar.png';
    }

    return rtrim(BASE_URL, '/') . '/assets/images/default-avatar.png';
}


/*
|--------------------------------------------------------------------------
| TAILLE FICHIER
|--------------------------------------------------------------------------
*/

function formatFileSize(?int $bytes): string
{
    if ($bytes === null || $bytes < 0) {
        return '';
    }

    if ($bytes < 1024) {
        return $bytes . ' o';
    }

    if ($bytes < 1024 * 1024) {
        return round($bytes / 1024, 1) . ' Ko';
    }

    if ($bytes < 1024 * 1024 * 1024) {
        return round($bytes / (1024 * 1024), 1) . ' Mo';
    }

    return round($bytes / (1024 * 1024 * 1024), 1) . ' Go';
}


/*
|--------------------------------------------------------------------------
| LABEL STATUT
|--------------------------------------------------------------------------
*/

function statutLabel(string $statut): string
{
    return CDR_LABELS[$statut] ?? ucfirst(str_replace('_', ' ', $statut));
}


/*
|--------------------------------------------------------------------------
| LABEL DOCUMENT
|--------------------------------------------------------------------------
*/

function documentLabel(string $type): string
{
    return CDR_DOCUMENT_LABELS[$type]
        ?? ucfirst(str_replace('_', ' ', $type));
}


/*
|--------------------------------------------------------------------------
| VÉRIFIER UNE CANDIDATURE APPARTENANT À L'ENTREPRISE
|--------------------------------------------------------------------------
*/

function getCandidatureAutorisee(
    PDO $pdo,
    int $idCandidature,
    int $idEntreprise
): ?array {

    $stmt = $pdo->prepare("
        SELECT
            c.id_candidature,
            c.id_offre,
            c.id_poste,
            c.id_utilisateur,
            c.lettre_motivation,
            c.statut,
            c.archive,
            c.score_candidature,
            c.source,
            c.date_candidature,
            c.updated_at,

            o.titre AS offre_titre,
            o.description AS offre_description,
            o.missions AS offre_missions,
            o.profil_recherche AS offre_profil_recherche,
            o.avantages AS offre_avantages,
            o.lieu AS offre_lieu,
            o.type_contrat,
            o.niveau_experience AS offre_niveau_experience,
            o.date_publication,
            o.date_limite,
            o.statut AS offre_statut,
            o.teletravail,

            p.titre_poste,
            p.description AS poste_description,
            p.profil_recherche AS poste_profil_recherche,
            p.niveau_experience AS poste_niveau_experience,
            p.nombre_de_candidats_voulus

        FROM candidatures c

        INNER JOIN offres_emploi o
            ON o.id_offre = c.id_offre

        INNER JOIN postes_offre p
            ON p.id_poste = c.id_poste

        WHERE c.id_candidature = ?
          AND o.id_entreprise = ?

        LIMIT 1
    ");

    $stmt->execute([
        $idCandidature,
        $idEntreprise
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}


/*
|--------------------------------------------------------------------------
| HELPERS NOTIFICATIONS
|--------------------------------------------------------------------------
*/

/**
 * Retourne le nom affiché d'un utilisateur (pour les notifications).
 */
function nomUtilisateur(PDO $pdo, int $idUtilisateur): string
{
    try {
        $stmt = $pdo->prepare("
            SELECT prenom, nom
            FROM utilisateurs
            WHERE id_utilisateur = ?
            LIMIT 1
        ");
        $stmt->execute([$idUtilisateur]);

        $u = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$u) {
            return 'Un utilisateur';
        }

        $nom = trim(
            ($u['prenom'] ?? '') . ' ' . ($u['nom'] ?? '')
        );

        return $nom !== '' ? $nom : 'Un utilisateur';

    } catch (Throwable $e) {
        return 'Un utilisateur';
    }
}

/**
 * Retourne le nom de l'entreprise du recruteur.
 */
function nomEntrepriseRecruteur(
    PDO $pdo,
    int $idEntreprise
): string {
    try {
        $stmt = $pdo->prepare("
            SELECT nom
            FROM entreprises
            WHERE id_entreprise = ?
            LIMIT 1
        ");
        $stmt->execute([$idEntreprise]);

        $nom = $stmt->fetchColumn();

        return $nom !== false && $nom !== ''
            ? (string) $nom
            : 'l\'entreprise';

    } catch (Throwable $e) {
        return 'l\'entreprise';
    }
}

/**
 * Insère une notification côté PHP.
 */
function createNotification(
    PDO $pdo,
    int $idDestinataire,
    int $idEmetteur,
    string $titre,
    string $message,
    string $typeNotification,
    string $referenceType,
    int $referenceId,
    string $priorite = 'normale'
): void {
    if (
        $idDestinataire <= 0 ||
        $idEmetteur <= 0 ||
        $idDestinataire === $idEmetteur
    ) {
        return;
    }

    $titre = mb_substr($titre, 0, 150);

    $stmt = $pdo->prepare("
        INSERT INTO notifications
            (id_utilisateur, id_emetteur, titre, message,
             type_notification, reference_id, reference_type,
             priorite, lu, canal, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'app', NOW())
    ");

    $stmt->execute([
        $idDestinataire,
        $idEmetteur,
        $titre,
        $message,
        $typeNotification,
        $referenceId,
        $referenceType,
        $priorite,
    ]);
}

/**
 * Retourne le titre, message et priorité d'une notification
 * en fonction du nouveau statut de candidature.
 */
function getNotificationForStatut(
    string $nouveauStatut,
    string $nomEntreprise,
    string $titrePoste
): ?array {

    $contexte = 'l\'entreprise "' . $nomEntreprise . '"';

    return match ($nouveauStatut) {

        'consultee' => [
            'titre'    => 'Votre candidature a été consultée',
            'message'  => $contexte . ' a consulté votre candidature.',
            'priorite' => 'normale',
        ],

        'en_etude' => [
            'titre'    => 'Votre candidature est en cours d\'étude',
            'message'  => $contexte . ' étudie votre candidature.',
            'priorite' => 'normale',
        ],

        'preselection' => [
            'titre'    => 'Bonne nouvelle : vous êtes présélectionné(e)',
            'message'  => $contexte . ' vous a présélectionné(e) pour le poste "'
                          . $titrePoste . '".',
            'priorite' => 'normale',
        ],

        'entretien' => [
            'titre'    => 'Invitation à un entretien',
            'message'  => $contexte . ' vous invite à un entretien pour le poste "'
                          . $titrePoste . '".',
            'priorite' => 'haute',
        ],

        'test_technique' => [
            'titre'    => 'Test technique à réaliser',
            'message'  => $contexte . ' vous demande de passer un test technique pour le poste "'
                          . $titrePoste . '".',
            'priorite' => 'haute',
        ],

        'negociation' => [
            'titre'    => 'Phase de négociation',
            'message'  => $contexte . ' souhaite négocier avec vous pour le poste "'
                          . $titrePoste . '".',
            'priorite' => 'haute',
        ],

        'acceptee' => [
            'titre'    => 'Félicitations, votre candidature est acceptée !',
            'message'  => $contexte . ' a accepté votre candidature pour le poste "'
                          . $titrePoste . '".',
            'priorite' => 'haute',
        ],

        'refusee' => [
            'titre'    => 'Votre candidature n\'a pas été retenue',
            'message'  => $contexte . ' n\'a pas retenu votre candidature pour le poste "'
                          . $titrePoste . '".',
            'priorite' => 'normale',
        ],

        default => null,
    };
}


/*
|--------------------------------------------------------------------------
| ACTION
|--------------------------------------------------------------------------
*/

$action = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse([
        'success' => false,
        'message' => 'Méthode HTTP non autorisée.'
    ], 405);
}

$idEntreprise = getIdEntreprise($pdo, $idUtilisateur);

if (!$idEntreprise) {
    jsonResponse([
        'success' => false,
        'message' => 'Aucune entreprise associée à ce compte.',
        'no_entreprise' => true
    ]);
}


/*
|--------------------------------------------------------------------------
| TRAITEMENT
|--------------------------------------------------------------------------
*/

try {

    /*
    |--------------------------------------------------------------------------
    | 1. STATISTIQUES
    |--------------------------------------------------------------------------
    */

    if ($action === 'get_stats') {

        $stmt = $pdo->prepare("
            SELECT
                COUNT(*) AS total,

                SUM(
                    CASE
                        WHEN c.statut = 'en_attente'
                        THEN 1
                        ELSE 0
                    END
                ) AS nouvelles,

                SUM(
                    CASE
                        WHEN c.statut IN (
                            'consultee',
                            'en_etude',
                            'preselection',
                            'entretien',
                            'test_technique',
                            'negociation'
                        )
                        THEN 1
                        ELSE 0
                    END
                ) AS en_cours,

                SUM(
                    CASE
                        WHEN c.statut = 'acceptee'
                        THEN 1
                        ELSE 0
                    END
                ) AS acceptees,

                SUM(
                    CASE
                        WHEN c.statut = 'refusee'
                        THEN 1
                        ELSE 0
                    END
                ) AS refusees

            FROM candidatures c

            INNER JOIN offres_emploi o
                ON o.id_offre = c.id_offre

            WHERE o.id_entreprise = ?
        ");

        $stmt->execute([$idEntreprise]);

        $stats = $stmt->fetch(PDO::FETCH_ASSOC);

        jsonResponse([
            'success' => true,
            'stats' => [
                'total'     => (int) ($stats['total'] ?? 0),
                'nouvelles' => (int) ($stats['nouvelles'] ?? 0),
                'en_cours'  => (int) ($stats['en_cours'] ?? 0),
                'acceptees' => (int) ($stats['acceptees'] ?? 0),
                'refusees'  => (int) ($stats['refusees'] ?? 0),
            ]
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | 2. LISTE DES CANDIDATURES
    |--------------------------------------------------------------------------
    */

    if ($action === 'get_candidatures') {

        $q = trim((string) ($_POST['q'] ?? ''));

        $filtreStatut = trim(
            (string) ($_POST['statut'] ?? '')
        );

        $idOffreFiltre = (int) (
            $_POST['id_offre'] ?? 0
        );

        $idPosteFiltre = (int) (
            $_POST['id_poste'] ?? 0
        );

        $sql = "
            SELECT
                c.id_candidature,
                c.id_offre,
                c.id_poste,
                c.id_utilisateur AS id_candidat,
                c.statut,
                c.date_candidature,
                c.updated_at,

                o.titre AS offre_titre,

                p.titre_poste,

                u.nom,
                u.prenom,
                u.email,

                (
                    SELECT mp.chemin_fichier
                    FROM medias_profil mp
                    WHERE mp.id_utilisateur = u.id_utilisateur
                      AND mp.type_media = 'photo_profil'
                      AND mp.est_actif = 1
                    ORDER BY mp.id_media DESC
                    LIMIT 1
                ) AS photo

            FROM candidatures c

            INNER JOIN offres_emploi o
                ON o.id_offre = c.id_offre

            INNER JOIN postes_offre p
                ON p.id_poste = c.id_poste

            INNER JOIN utilisateurs u
                ON u.id_utilisateur = c.id_utilisateur

            WHERE o.id_entreprise = ?
        ";

        $params = [$idEntreprise];


        /*
        |--------------------------------------------------------------------------
        | FILTRE STATUT
        |--------------------------------------------------------------------------
        */

        if (
            $filtreStatut !== ''
            && in_array($filtreStatut, CDR_STATUTS, true)
        ) {
            $sql .= " AND c.statut = ? ";
            $params[] = $filtreStatut;
        }


        /*
        |--------------------------------------------------------------------------
        | FILTRE OFFRE
        |--------------------------------------------------------------------------
        */

        if ($idOffreFiltre > 0) {
            $sql .= " AND c.id_offre = ? ";
            $params[] = $idOffreFiltre;
        }


        /*
        |--------------------------------------------------------------------------
        | FILTRE POSTE
        |--------------------------------------------------------------------------
        */

        if ($idPosteFiltre > 0) {
            $sql .= " AND c.id_poste = ? ";
            $params[] = $idPosteFiltre;
        }


        /*
        |--------------------------------------------------------------------------
        | RECHERCHE
        |--------------------------------------------------------------------------
        */

        if ($q !== '') {

            $sql .= "
                AND (
                    u.nom LIKE ?
                    OR u.prenom LIKE ?
                    OR CONCAT(u.prenom, ' ', u.nom) LIKE ?
                    OR CONCAT(u.nom, ' ', u.prenom) LIKE ?
                    OR u.email LIKE ?
                    OR o.titre LIKE ?
                    OR p.titre_poste LIKE ?
                )
            ";

            $search = '%' . $q . '%';

            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }


        /*
        |--------------------------------------------------------------------------
        | TRI
        |--------------------------------------------------------------------------
        */

        $sql .= "
            ORDER BY
                CASE c.statut
                    WHEN 'en_attente' THEN 1
                    WHEN 'consultee' THEN 2
                    WHEN 'en_etude' THEN 3
                    WHEN 'preselection' THEN 4
                    WHEN 'entretien' THEN 5
                    WHEN 'test_technique' THEN 6
                    WHEN 'negociation' THEN 7
                    WHEN 'acceptee' THEN 8
                    WHEN 'refusee' THEN 9
                    WHEN 'retiree' THEN 10
                    ELSE 11
                END,
                c.date_candidature DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $candidatures = [];

        foreach ($rows as $row) {

            $candidatures[] = [
                'id_candidature' => (int) $row['id_candidature'],
                'id_offre'       => (int) $row['id_offre'],
                'id_poste'       => (int) $row['id_poste'],
                'id_candidat'    => (int) $row['id_candidat'],

                'nom'            => $row['nom'],
                'prenom'         => $row['prenom'],
                'nom_complet'    => trim(
                    $row['prenom'] . ' ' . $row['nom']
                ),

                'email'          => $row['email'],

                'photo'          => profilePhotoUrl(
                    $row['photo'] ?? null
                ),

                'offre_titre'    => $row['offre_titre'],
                'titre_poste'    => $row['titre_poste'],

                'statut'         => $row['statut'],
                'statut_label'   => statutLabel($row['statut']),

                'date_candidature' => $row['date_candidature'],
                'date_relative'    => timeAgoFr(
                    $row['date_candidature']
                )
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | INFOS SUR LE FILTRE ACTIF
        |--------------------------------------------------------------------------
        */

        $filtreActif = null;

        if ($idOffreFiltre > 0) {
            $stmt = $pdo->prepare("
                SELECT titre
                FROM offres_emploi
                WHERE id_offre = ?
                  AND id_entreprise = ?
                LIMIT 1
            ");
            $stmt->execute([$idOffreFiltre, $idEntreprise]);
            $offreTitre = $stmt->fetchColumn();

            if ($offreTitre !== false) {
                $filtreActif = [
                    'type'      => 'offre',
                    'id'        => $idOffreFiltre,
                    'libelle'   => (string) $offreTitre,
                ];
            }
        }

        if ($idPosteFiltre > 0) {
            $stmt = $pdo->prepare("
                SELECT po.titre_poste
                FROM postes_offre po
                INNER JOIN offres_emploi o ON o.id_offre = po.id_offre
                WHERE po.id_poste = ?
                  AND o.id_entreprise = ?
                LIMIT 1
            ");
            $stmt->execute([$idPosteFiltre, $idEntreprise]);
            $posteTitre = $stmt->fetchColumn();

            if ($posteTitre !== false) {
                $filtreActif = [
                    'type'    => 'poste',
                    'id'      => $idPosteFiltre,
                    'libelle' => (string) $posteTitre,
                ];
            }
        }


        jsonResponse([
            'success' => true,
            'candidatures' => $candidatures,
            'count' => count($candidatures),
            'filtre_actif' => $filtreActif,
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | 3. LISTE DES OFFRES POUR LE FILTRE
    |--------------------------------------------------------------------------
    */

    if ($action === 'get_offres_filtre') {

        $stmt = $pdo->prepare("
            SELECT
                id_offre,
                titre,
                date_publication
            FROM offres_emploi
            WHERE id_entreprise = ?
            ORDER BY date_publication DESC
        ");

        $stmt->execute([$idEntreprise]);

        $offres = [];

        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $offres[] = [
                'id_offre' => (int) $row['id_offre'],
                'titre' => $row['titre']
            ];
        }

        jsonResponse([
            'success' => true,
            'offres' => $offres
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | 4. DÉTAIL D'UNE CANDIDATURE
    |--------------------------------------------------------------------------
    */

    if ($action === 'get_candidature_detail') {

        $idCandidature = (int) (
            $_POST['id_candidature'] ?? 0
        );

        if ($idCandidature <= 0) {
            jsonResponse([
                'success' => false,
                'message' => 'Candidature invalide.'
            ], 400);
        }


        /*
        |--------------------------------------------------------------------------
        | Vérification d'accès
        |--------------------------------------------------------------------------
        */

        $candidature = getCandidatureAutorisee(
            $pdo,
            $idCandidature,
            $idEntreprise
        );

        if (!$candidature) {
            jsonResponse([
                'success' => false,
                'message' => 'Candidature introuvable ou non autorisée.'
            ], 404);
        }

        $idCandidat = (int) $candidature['id_utilisateur'];
        $idPoste    = (int) $candidature['id_poste'];


        /*
        |--------------------------------------------------------------------------
        | Première consultation
        |--------------------------------------------------------------------------
        */

        if ($candidature['statut'] === 'en_attente') {

            $pdo->beginTransaction();

            try {

                $stmt = $pdo->prepare("
                    UPDATE candidatures
                    SET statut = 'consultee'
                    WHERE id_candidature = ?
                      AND statut = 'en_attente'
                ");

                $stmt->execute([
                    $idCandidature
                ]);


                $stmt = $pdo->prepare("
                    INSERT INTO historique_statuts_candidatures
                    (
                        id_candidature,
                        statut
                    )
                    VALUES
                    (
                        ?,
                        'consultee'
                    )
                ");

                $stmt->execute([
                    $idCandidature
                ]);


                $nomEntreprise = nomEntrepriseRecruteur(
                    $pdo,
                    (int) $idEntreprise
                );

                $titrePoste = (string) (
                    $candidature['titre_poste'] ?? 'ce poste'
                );

                $notif = getNotificationForStatut(
                    'consultee',
                    $nomEntreprise,
                    $titrePoste
                );

                if ($notif !== null) {
                    createNotification(
                        $pdo,
                        $idCandidat,
                        (int) $idUtilisateur,
                        $notif['titre'],
                        $notif['message'],
                        'candidature',
                        'candidature',
                        $idCandidature,
                        $notif['priorite']
                    );
                }


                $pdo->commit();

                $candidature['statut'] = 'consultee';

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | PROFIL DU CANDIDAT
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                u.id_utilisateur,
                u.nom,
                u.prenom,
                u.email,
                u.telephone,

                p.titre_professionnel,
                p.biographie,
                p.statut_professionnel,
                p.localisation,

                a.pays,
                a.province,
                a.commune,
                a.zone,
                a.quartier,
                a.avenue,
                a.adresse_complete

            FROM utilisateurs u

            LEFT JOIN profils p
                ON p.id_utilisateur = u.id_utilisateur

            LEFT JOIN adresses a
                ON a.id_utilisateur = u.id_utilisateur

            WHERE u.id_utilisateur = ?

            LIMIT 1
        ");

        $stmt->execute([$idCandidat]);

        $profil = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];


        /*
        |--------------------------------------------------------------------------
        | PHOTO
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                chemin_fichier,
                nom_fichier
            FROM medias_profil

            WHERE id_utilisateur = ?
              AND type_media = 'photo_profil'
              AND est_actif = 1

            ORDER BY id_media DESC

            LIMIT 1
        ");

        $stmt->execute([$idCandidat]);

        $photo = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

        $profil['photo'] = profilePhotoUrl(
            $photo['chemin_fichier'] ?? null
        );


        /*
        |--------------------------------------------------------------------------
        | EXPÉRIENCES
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                id_experience,
                poste,
                entreprise,
                description,
                date_debut,
                date_fin,
                est_actuel

            FROM experiences

            WHERE id_utilisateur = ?

            ORDER BY
                est_actuel DESC,
                date_debut DESC,
                id_experience DESC

            LIMIT 3
        ");

        $stmt->execute([$idCandidat]);

        $experiences = $stmt->fetchAll(PDO::FETCH_ASSOC);


        /*
        |--------------------------------------------------------------------------
        | FORMATIONS
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                f.id_formation,
                f.filiere,
                f.niveau,
                f.diplome_obtenu,
                f.date_debut,
                f.date_fin,
                f.est_en_cours,

                u.nom_universite,
                u.ville

            FROM formations f

            INNER JOIN universites u
                ON u.id_universite = f.id_universite

            WHERE f.id_utilisateur = ?

            ORDER BY
                f.est_en_cours DESC,
                f.date_debut DESC,
                f.id_formation DESC

            LIMIT 3
        ");

        $stmt->execute([$idCandidat]);

        $formations = $stmt->fetchAll(PDO::FETCH_ASSOC);


        /*
        |--------------------------------------------------------------------------
        | COMPÉTENCES DEMANDÉES PAR LE POSTE
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                c.id_competence,
                c.nom_competence

            FROM offre_competences oc

            INNER JOIN competences c
                ON c.id_competence = oc.id_competence

            WHERE oc.id_poste = ?

            ORDER BY c.nom_competence ASC
        ");

        $stmt->execute([$idPoste]);

        $competencesRecherchees = $stmt->fetchAll(PDO::FETCH_ASSOC);


        /*
        |--------------------------------------------------------------------------
        | COMPÉTENCES DU CANDIDAT
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                c.id_competence,
                c.nom_competence,
                uc.niveau

            FROM utilisateur_competence uc

            INNER JOIN competences c
                ON c.id_competence = uc.id_competence

            WHERE uc.id_utilisateur = ?

            ORDER BY c.nom_competence ASC
        ");

        $stmt->execute([$idCandidat]);

        $competencesCandidat = $stmt->fetchAll(PDO::FETCH_ASSOC);


        /*
        |--------------------------------------------------------------------------
        | CALCUL DES CORRESPONDANCES
        |--------------------------------------------------------------------------
        */

        $idsRecherchees = [];

        foreach ($competencesRecherchees as $competence) {
            $idsRecherchees[] = (int) $competence['id_competence'];
        }

        $idsCandidat = [];

        foreach ($competencesCandidat as $competence) {
            $idsCandidat[] = (int) $competence['id_competence'];
        }

        $idsCorrespondants = array_values(
            array_intersect(
                $idsRecherchees,
                $idsCandidat
            )
        );

        $nbCorrespondances = count($idsCorrespondants);
        $nbRecherchees     = count($idsRecherchees);


        /*
        |--------------------------------------------------------------------------
        | MARQUER LES COMPÉTENCES
        |--------------------------------------------------------------------------
        */

        foreach ($competencesRecherchees as &$competence) {

            $competence['correspond'] = in_array(
                (int) $competence['id_competence'],
                $idsCandidat,
                true
            );
        }

        unset($competence);


        /*
        |--------------------------------------------------------------------------
        | DOCUMENTS DE LA CANDIDATURE
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                cd.id_candidature_document,
                cd.id_document,
                cd.type_document,
                cd.created_at,

                d.id_utilisateur,
                d.nom_fichier,
                d.chemin_fichier,
                d.taille_fichier,
                d.extension_fichier,
                d.est_principal,
                d.statut

            FROM candidature_documents cd

            INNER JOIN documents_utilisateur d
                ON d.id_document = cd.id_document

            WHERE cd.id_candidature = ?
              AND d.id_utilisateur = ?
              AND d.statut = 'actif'

            ORDER BY
                CASE cd.type_document
                    WHEN 'cv' THEN 1
                    WHEN 'diplome' THEN 2
                    WHEN 'certificat_travail' THEN 3
                    WHEN 'attestation_stage' THEN 4
                    WHEN 'lettre_recommandation' THEN 5
                    WHEN 'carte_identite' THEN 6
                    ELSE 7
                END,
                cd.created_at DESC
        ");

        $stmt->execute([
            $idCandidature,
            $idCandidat
        ]);

        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);


        /*
        |--------------------------------------------------------------------------
        | FORMATAGE DES DOCUMENTS
        |--------------------------------------------------------------------------
        */

        foreach ($documents as &$document) {

            $document['id_document'] = (int) $document['id_document'];

            $document['id_candidature_document'] =
                (int) $document['id_candidature_document'];

            $document['type_label'] = documentLabel(
                $document['type_document']
            );

            $document['taille_formatee'] = formatFileSize(
                $document['taille_fichier'] !== null
                    ? (int) $document['taille_fichier']
                    : null
            );

            $document['url'] = fileUrl(
                $document['chemin_fichier']
            );
        }

        unset($document);


        /*
        |--------------------------------------------------------------------------
        | HISTORIQUE
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                id_historique,
                statut,
                commentaire,
                created_at

            FROM historique_statuts_candidatures

            WHERE id_candidature = ?

            ORDER BY created_at ASC, id_historique ASC
        ");

        $stmt->execute([$idCandidature]);

        $timeline = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($timeline as &$event) {

            $event['id_historique'] =
                (int) $event['id_historique'];

            $event['statut_label'] = statutLabel(
                $event['statut']
            );

            $event['date_relative'] = timeAgoFr(
                $event['created_at']
            );
        }

        unset($event);


        /*
        |--------------------------------------------------------------------------
        | RÉPONSE CANDIDATURE
        |--------------------------------------------------------------------------
        */

        $candidatureResponse = [

            'id_candidature' => (int) $candidature['id_candidature'],

            'id_candidat' => $idCandidat,

            'id_offre' => (int) $candidature['id_offre'],

            'id_poste' => $idPoste,

            'statut' => $candidature['statut'],

            'statut_label' => statutLabel(
                $candidature['statut']
            ),

            'lettre_motivation' =>
                $candidature['lettre_motivation'],

            'date_candidature' =>
                $candidature['date_candidature'],

            'updated_at' =>
                $candidature['updated_at'],

            'date_relative' =>
                timeAgoFr($candidature['date_candidature']),

            'score_candidature' =>
                $candidature['score_candidature'] !== null
                    ? (int) $candidature['score_candidature']
                    : null,

            'source' =>
                $candidature['source'],

            'offre_titre' =>
                $candidature['offre_titre'],

            'offre_description' =>
                $candidature['offre_description'],

            'offre_missions' =>
                $candidature['offre_missions'],

            'offre_profil_recherche' =>
                $candidature['offre_profil_recherche'],

            'offre_avantages' =>
                $candidature['offre_avantages'],

            'offre_lieu' =>
                $candidature['offre_lieu'],

            'type_contrat' =>
                $candidature['type_contrat'],

            'offre_niveau_experience' =>
                $candidature['offre_niveau_experience'],

            'date_limite' =>
                $candidature['date_limite'],

            'offre_statut' =>
                $candidature['offre_statut'],

            'teletravail' =>
                (bool) $candidature['teletravail'],

            'titre_poste' =>
                $candidature['titre_poste'],

            'poste_description' =>
                $candidature['poste_description'],

            'poste_profil_recherche' =>
                $candidature['poste_profil_recherche'],

            'poste_niveau_experience' =>
                $candidature['poste_niveau_experience'],

            'nombre_de_candidats_voulus' =>
                (int) $candidature['nombre_de_candidats_voulus'],
        ];


        /*
        |--------------------------------------------------------------------------
        | RÉPONSE FINALE
        |--------------------------------------------------------------------------
        */

        jsonResponse([
            'success' => true,

            'candidature' => $candidatureResponse,

            'profil' => $profil,

            'experiences' => $experiences,

            'formations' => $formations,

            'competences' => $competencesCandidat,

            'competences_recherchees' =>
                $competencesRecherchees,

            'nb_correspondances' =>
                $nbCorrespondances,

            'nb_recherchees' =>
                $nbRecherchees,

            'documents' =>
                $documents,

            'timeline' =>
                $timeline,

            'peut_changer_statut' =>
                !in_array(
                    $candidature['statut'],
                    ['retiree'],
                    true
                )
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | 5. MODIFICATION DU STATUT
    |--------------------------------------------------------------------------
    */

    if ($action === 'update_statut') {

        $idCandidature = (int) (
            $_POST['id_candidature'] ?? 0
        );

        $nouveauStatut = trim(
            (string) ($_POST['statut'] ?? '')
        );

        $commentaire = trim(
            (string) ($_POST['commentaire'] ?? '')
        );


        if ($idCandidature <= 0) {
            jsonResponse([
                'success' => false,
                'message' => 'Candidature invalide.'
            ], 400);
        }


        if (!in_array(
            $nouveauStatut,
            CDR_STATUTS,
            true
        )) {
            jsonResponse([
                'success' => false,
                'message' => 'Statut de candidature invalide.'
            ], 400);
        }


        /*
        |--------------------------------------------------------------------------
        | Vérification propriétaire
        |--------------------------------------------------------------------------
        */

        $candidature = getCandidatureAutorisee(
            $pdo,
            $idCandidature,
            $idEntreprise
        );

        if (!$candidature) {
            jsonResponse([
                'success' => false,
                'message' => 'Candidature introuvable ou non autorisée.'
            ], 404);
        }


        $ancienStatut = $candidature['statut'];


        /*
        |--------------------------------------------------------------------------
        | Aucun changement
        |--------------------------------------------------------------------------
        */

        if ($ancienStatut === $nouveauStatut) {
            jsonResponse([
                'success' => true,
                'message' => 'Le statut est déjà « ' .
                    statutLabel($nouveauStatut) . ' ».',

                'statut' => $nouveauStatut,

                'statut_label' =>
                    statutLabel($nouveauStatut)
            ]);
        }


        /*
        |--------------------------------------------------------------------------
        | TRANSACTION
        |--------------------------------------------------------------------------
        */

        $pdo->beginTransaction();

        try {

            $stmt = $pdo->prepare("
                UPDATE candidatures

                SET statut = ?

                WHERE id_candidature = ?
            ");

            $stmt->execute([
                $nouveauStatut,
                $idCandidature
            ]);


            $stmt = $pdo->prepare("
                INSERT INTO historique_statuts_candidatures
                (
                    id_candidature,
                    statut,
                    commentaire
                )
                VALUES
                (
                    ?,
                    ?,
                    ?
                )
            ");

            $stmt->execute([
                $idCandidature,
                $nouveauStatut,
                $commentaire !== ''
                    ? $commentaire
                    : null
            ]);


            $idCandidat = (int) $candidature['id_utilisateur'];

            $nomEntreprise = nomEntrepriseRecruteur(
                $pdo,
                (int) $idEntreprise
            );

            $titrePoste = (string) (
                $candidature['titre_poste'] ?? 'ce poste'
            );

            $notif = getNotificationForStatut(
                $nouveauStatut,
                $nomEntreprise,
                $titrePoste
            );

            if ($notif !== null) {
                createNotification(
                    $pdo,
                    $idCandidat,
                    (int) $idUtilisateur,
                    $notif['titre'],
                    $notif['message'],
                    'candidature',
                    'candidature',
                    $idCandidature,
                    $notif['priorite']
                );
            }


            $pdo->commit();

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }


        jsonResponse([
            'success' => true,

            'message' =>
                'Statut mis à jour avec succès.',

            'ancien_statut' =>
                $ancienStatut,

            'ancien_statut_label' =>
                statutLabel($ancienStatut),

            'statut' =>
                $nouveauStatut,

            'statut_label' =>
                statutLabel($nouveauStatut)
        ]);
    }


    /*
    |--------------------------------------------------------------------------
    | ACTION INCONNUE
    |--------------------------------------------------------------------------
    */

    jsonResponse([
        'success' => false,
        'message' => 'Action inconnue : ' . $action
    ], 400);


} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    jsonResponse([
        'success' => false,
        'message' => 'Une erreur est survenue lors du traitement de la candidature.'
    ], 500);
}