<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = (int)(
    $user['id_utilisateur']
    ?? $user['id']
    ?? 0
);

if ($idUtilisateur <= 0) {
    http_response_code(401);
    exit('Utilisateur non authentifié.');
}

/*
|--------------------------------------------------------------------------
| CONFIGURATION
|--------------------------------------------------------------------------
*/

$baseUrl = defined('BASE_URL')
    ? BASE_URL
    : '/reseau/';

$activeStatuses = [
    'en_attente',
    'consultee',
    'en_etude',
    'preselection',
    'entretien',
    'test_technique',
    'negociation'
];

$terminalStatuses = [
    'acceptee',
    'refusee',
    'retiree'
];

$statusLabels = [
    'en_attente'     => 'En attente',
    'consultee'      => 'Consultée',
    'en_etude'       => 'En étude',
    'preselection'   => 'Présélection',
    'entretien'      => 'Entretien',
    'test_technique' => 'Test technique',
    'negociation'    => 'Négociation',
    'acceptee'       => 'Acceptée',
    'refusee'        => 'Refusée',
    'retiree'        => 'Retirée'
];

/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function jsonResponse(
    array $data,
    int $status = 200
): never {

    http_response_code($status);

    header(
        'Content-Type: application/json; charset=utf-8'
    );

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_SLASHES
    );

    exit;
}


function logoUrl(?string $logo): string
{
    if (!$logo) {
        return '';
    }

    if (
        str_starts_with($logo, 'http://') ||
        str_starts_with($logo, 'https://') ||
        str_starts_with($logo, '/')
    ) {
        return $logo;
    }

    $baseUrl = defined('BASE_URL')
        ? BASE_URL
        : '/reseau/';

    return rtrim($baseUrl, '/')
        . '/'
        . ltrim($logo, '/');
}


function timeAgoFr(?string $date): string
{
    if (!$date) {
        return '';
    }

    try {

        $created = new DateTime($date);
        $now     = new DateTime();

        $diff = $now->diff($created);

        if ($diff->y > 0) {

            return 'Il y a '
                . $diff->y
                . ' an'
                . ($diff->y > 1 ? 's' : '');
        }

        if ($diff->m > 0) {

            return 'Il y a '
                . $diff->m
                . ' mois';
        }

        if ($diff->d > 0) {

            return 'Il y a '
                . $diff->d
                . ' jour'
                . ($diff->d > 1 ? 's' : '');
        }

        if ($diff->h > 0) {

            return 'Il y a '
                . $diff->h
                . ' heure'
                . ($diff->h > 1 ? 's' : '');
        }

        if ($diff->i > 0) {

            return 'Il y a '
                . $diff->i
                . ' minute'
                . ($diff->i > 1 ? 's' : '');
        }

        return 'À l’instant';

    } catch (Throwable) {

        return '';
    }
}


function niveauExperienceLabel(
    ?string $niveau
): string {

    return match ($niveau) {

        'debutant' =>
            'Débutant',

        'junior' =>
            'Junior',

        'intermediaire' =>
            'Intermédiaire',

        'senior' =>
            'Senior',

        'expert' =>
            'Expert',

        default =>
            'Non précisé'
    };
}


function typeContratLabel(
    ?string $type
): string {

    return match ($type) {

        'cdi' =>
            'CDI',

        'cdd' =>
            'CDD',

        'stage' =>
            'Stage',

        'freelance' =>
            'Freelance',

        'temps_partiel' =>
            'Temps partiel',

        default =>
            'Non précisé'
    };
}


function getCandidatureAppartenant(
    PDO $pdo,
    int $idCandidature,
    int $idUtilisateur
): ?array {

    $sql = "
        SELECT
            c.*
        FROM candidatures c

        INNER JOIN postes_offre p
            ON p.id_poste = c.id_poste
           AND p.id_offre = c.id_offre

        WHERE c.id_candidature = ?
          AND c.id_utilisateur = ?

        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        $idCandidature,
        $idUtilisateur
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}


function insertHistorique(
    PDO $pdo,
    int $idCandidature,
    string $statut,
    ?string $commentaire = null
): void {

    $stmt = $pdo->prepare("
        INSERT INTO historique_statuts_candidatures
        (
            id_candidature,
            statut,
            commentaire
        )
        VALUES (?, ?, ?)
    ");

    $stmt->execute([
        $idCandidature,
        $statut,
        $commentaire
    ]);
}

/*
|--------------------------------------------------------------------------
| AJAX / ACTIONS
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = trim(
        (string)($_POST['action'] ?? '')
    );

    try {

        /*
        |--------------------------------------------------------------------------
        | STATISTIQUES
        |--------------------------------------------------------------------------
        */

        if ($action === 'get_stats') {

            $stmt = $pdo->prepare("
                SELECT

                    COUNT(*) AS total,

                    SUM(
                        CASE
                            WHEN statut IN (
                                'en_attente',
                                'consultee',
                                'en_etude',
                                'preselection',
                                'entretien',
                                'test_technique',
                                'negociation'
                            )
                            AND archive = 0
                            THEN 1
                            ELSE 0
                        END
                    ) AS en_cours,

                    SUM(
                        CASE
                            WHEN statut = 'acceptee'
                            THEN 1
                            ELSE 0
                        END
                    ) AS acceptees,

                    SUM(
                        CASE
                            WHEN statut IN (
                                'refusee',
                                'retiree'
                            )
                            THEN 1
                            ELSE 0
                        END
                    ) AS refusees

                FROM candidatures

                WHERE id_utilisateur = ?
            ");

            $stmt->execute([
                $idUtilisateur
            ]);

            $stats =
                $stmt->fetch(PDO::FETCH_ASSOC)
                ?: [];

            jsonResponse([
                'success' => true,

                'stats' => [

                    'total' =>
                        (int)($stats['total'] ?? 0),

                    'en_cours' =>
                        (int)($stats['en_cours'] ?? 0),

                    'acceptees' =>
                        (int)($stats['acceptees'] ?? 0),

                    'refusees' =>
                        (int)($stats['refusees'] ?? 0)
                ]
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | LISTE DES CANDIDATURES
        |--------------------------------------------------------------------------
        */

        if ($action === 'get_candidatures') {

            $search = trim(
                (string)($_POST['search'] ?? '')
            );

            $filter = trim(
                (string)($_POST['filter'] ?? 'all')
            );

            $sort = trim(
                (string)($_POST['sort'] ?? 'recent')
            );

            $where = [
                'c.id_utilisateur = ?'
            ];

            $params = [
                $idUtilisateur
            ];

            /*
            |--------------------------------------------------------------------------
            | RECHERCHE
            |--------------------------------------------------------------------------
            */

            if ($search !== '') {

                $where[] = "
                    (
                        p.titre_poste LIKE ?
                        OR o.titre LIKE ?
                        OR e.nom LIKE ?
                        OR o.lieu LIKE ?
                    )
                ";

                $searchLike =
                    '%' . $search . '%';

                $params[] = $searchLike;
                $params[] = $searchLike;
                $params[] = $searchLike;
                $params[] = $searchLike;
            }

            /*
            |--------------------------------------------------------------------------
            | FILTRES
            |--------------------------------------------------------------------------
            */

            if ($filter === 'en_cours') {

                $where[] = "
                    c.statut IN (
                        'en_attente',
                        'consultee',
                        'en_etude',
                        'preselection',
                        'entretien',
                        'test_technique',
                        'negociation'
                    )
                    AND c.archive = 0
                ";

            } elseif ($filter === 'acceptees') {

                $where[] =
                    "c.statut = 'acceptee'";

            } elseif ($filter === 'refusees') {

                $where[] =
                    "c.statut = 'refusee'";

            } elseif ($filter === 'retirees') {

                $where[] =
                    "c.statut = 'retiree'";

            } elseif ($filter === 'archivees') {

                $where[] =
                    "c.archive = 1";

            } elseif (
                $filter !== ''
                && $filter !== 'all'
            ) {

                if (
                    in_array(
                        $filter,
                        $activeStatuses,
                        true
                    )
                ) {

                    $where[] =
                        "c.statut = ?";

                    $params[] = $filter;
                }
            }

            /*
            |--------------------------------------------------------------------------
            | TRI
            |--------------------------------------------------------------------------
            */

            $orderBy = match ($sort) {

                'oldest' =>
                    'c.date_candidature ASC',

                'company' =>
                    'e.nom ASC, p.titre_poste ASC',

                'status' =>
                    'c.statut ASC, c.date_candidature DESC',

                default =>
                    'c.date_candidature DESC'
            };

            /*
            |--------------------------------------------------------------------------
            | REQUÊTE
            |--------------------------------------------------------------------------
            */

            $sql = "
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

                    p.titre_poste AS titre_poste,
                    p.titre_poste AS titre,
                    p.niveau_experience,
                    p.nombre_de_candidats_voulus,

                    o.titre AS titre_offre,
                    o.lieu,
                    o.type_contrat,
                    o.date_publication,
                    o.date_limite,
                    o.statut AS statut_offre,
                    o.teletravail,

                    e.id_entreprise,
                    e.nom AS entreprise_nom,
                    e.logo AS entreprise_logo,

                    CASE

                        WHEN c.statut = 'en_attente'
                            THEN 10

                        WHEN c.statut = 'consultee'
                            THEN 20

                        WHEN c.statut = 'en_etude'
                            THEN 35

                        WHEN c.statut = 'preselection'
                            THEN 50

                        WHEN c.statut = 'entretien'
                            THEN 70

                        WHEN c.statut = 'test_technique'
                            THEN 85

                        WHEN c.statut = 'negociation'
                            THEN 95

                        WHEN c.statut IN (
                            'acceptee',
                            'refusee',
                            'retiree'
                        )
                            THEN 100

                        ELSE 0

                    END AS progression

                FROM candidatures c

                INNER JOIN postes_offre p
                    ON p.id_poste = c.id_poste
                   AND p.id_offre = c.id_offre

                INNER JOIN offres_emploi o
                    ON o.id_offre = c.id_offre

                INNER JOIN entreprises e
                    ON e.id_entreprise = o.id_entreprise

                WHERE "
                . implode(
                    ' AND ',
                    $where
                )
                . "

                ORDER BY {$orderBy}
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute($params);

            $rows =
                $stmt->fetchAll(
                    PDO::FETCH_ASSOC
                );

            $result = [];

            foreach ($rows as $row) {

                $statut =
                    (string)$row['statut'];

                $result[] = [

                    'id_candidature' =>
                        (int)$row['id_candidature'],

                    'id_offre' =>
                        (int)$row['id_offre'],

                    'id_poste' =>
                        (int)$row['id_poste'],

                    'titre' =>
                        $row['titre_poste'],

                    'titre_poste' =>
                        $row['titre_poste'],

                    'titre_offre' =>
                        $row['titre_offre'],

                    'entreprise_nom' =>
                        $row['entreprise_nom'],

                    'entreprise_logo' =>
                        logoUrl(
                            $row['entreprise_logo']
                            ?? null
                        ),

                    'lieu' =>
                        $row['lieu'],

                    'type_contrat' =>
                        $row['type_contrat'],

                    'type_contrat_label' =>
                        typeContratLabel(
                            $row['type_contrat']
                        ),

                    'niveau_experience' =>
                        $row['niveau_experience'],

                    'niveau_experience_label' =>
                        niveauExperienceLabel(
                            $row['niveau_experience']
                        ),

                    'date_candidature' =>
                        $row['date_candidature'],

                    'temps_ecoule' =>
                        timeAgoFr(
                            $row['date_candidature']
                        ),

                    'date_limite' =>
                        $row['date_limite'],

                    'teletravail' =>
                        (bool)$row['teletravail'],

                    'statut' =>
                        $statut,

                    'statut_label' =>
                        $statusLabels[$statut]
                        ?? ucfirst($statut),

                    'archive' =>
                        (bool)$row['archive'],

                    'progression' =>
                        (int)$row['progression'],

                    'score_candidature' =>
                        $row['score_candidature']
                        !== null
                            ? (int)$row['score_candidature']
                            : null
                ];
            }

            jsonResponse([
                'success' => true,
                'candidatures' => $result
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | COMPTEURS DES FILTRES
        |--------------------------------------------------------------------------
        */

        if ($action === 'get_filter_counts') {

            $stmt = $pdo->prepare("
                SELECT

                    COUNT(*) AS total,

                    SUM(
                        CASE
                            WHEN statut IN (
                                'en_attente',
                                'consultee',
                                'en_etude',
                                'preselection',
                                'entretien',
                                'test_technique',
                                'negociation'
                            )
                            AND archive = 0
                            THEN 1
                            ELSE 0
                        END
                    ) AS en_cours,

                    SUM(
                        CASE
                            WHEN statut = 'acceptee'
                            THEN 1
                            ELSE 0
                        END
                    ) AS acceptees,

                    SUM(
                        CASE
                            WHEN statut = 'refusee'
                            THEN 1
                            ELSE 0
                        END
                    ) AS refusees,

                    SUM(
                        CASE
                            WHEN statut = 'retiree'
                            THEN 1
                            ELSE 0
                        END
                    ) AS retirees,

                    SUM(
                        CASE
                            WHEN archive = 1
                            THEN 1
                            ELSE 0
                        END
                    ) AS archivees

                FROM candidatures

                WHERE id_utilisateur = ?
            ");

            $stmt->execute([
                $idUtilisateur
            ]);

            $counts =
                $stmt->fetch(PDO::FETCH_ASSOC)
                ?: [];

            jsonResponse([
                'success' => true,

                'counts' => [

                    'all' =>
                        (int)($counts['total'] ?? 0),

                    'en_cours' =>
                        (int)($counts['en_cours'] ?? 0),

                    'acceptees' =>
                        (int)($counts['acceptees'] ?? 0),

                    'refusees' =>
                        (int)($counts['refusees'] ?? 0),

                    'retirees' =>
                        (int)($counts['retirees'] ?? 0),

                    'archivees' =>
                        (int)($counts['archivees'] ?? 0)
                ]
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | RETIRER UNE CANDIDATURE
        |--------------------------------------------------------------------------
        */

        if ($action === 'withdraw_candidature') {

            $idCandidature =
                (int)(
                    $_POST['id_candidature']
                    ?? 0
                );

            if ($idCandidature <= 0) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Candidature invalide.'
                ], 400);
            }

            $candidature =
                getCandidatureAppartenant(
                    $pdo,
                    $idCandidature,
                    $idUtilisateur
                );

            if (!$candidature) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Candidature introuvable.'
                ], 404);
            }

            if (
                !in_array(
                    $candidature['statut'],
                    $activeStatuses,
                    true
                )
            ) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Cette candidature ne peut plus être retirée.'
                ], 400);
            }

            $pdo->beginTransaction();

            try {

                $stmt = $pdo->prepare("
                    UPDATE candidatures

                    SET statut = 'retiree'

                    WHERE id_candidature = ?
                      AND id_utilisateur = ?
                ");

                $stmt->execute([
                    $idCandidature,
                    $idUtilisateur
                ]);

                insertHistorique(
                    $pdo,
                    $idCandidature,
                    'retiree',
                    'Candidature retirée par le candidat.'
                );

                $pdo->commit();

                jsonResponse([
                    'success' => true,
                    'message' =>
                        'Votre candidature a été retirée.'
                ]);

            } catch (Throwable $e) {

                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                throw $e;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | ARCHIVER UNE CANDIDATURE
        |--------------------------------------------------------------------------
        */

        if ($action === 'archive_candidature') {

            $idCandidature =
                (int)(
                    $_POST['id_candidature']
                    ?? 0
                );

            if ($idCandidature <= 0) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Candidature invalide.'
                ], 400);
            }

            $candidature =
                getCandidatureAppartenant(
                    $pdo,
                    $idCandidature,
                    $idUtilisateur
                );

            if (!$candidature) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Candidature introuvable.'
                ], 404);
            }

            if (
                !in_array(
                    $candidature['statut'],
                    $terminalStatuses,
                    true
                )
            ) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Seules les candidatures terminées peuvent être archivées.'
                ], 400);
            }

            $stmt = $pdo->prepare("
                UPDATE candidatures

                SET archive = 1

                WHERE id_candidature = ?
                  AND id_utilisateur = ?
            ");

            $stmt->execute([
                $idCandidature,
                $idUtilisateur
            ]);

            jsonResponse([
                'success' => true,
                'message' =>
                    'Candidature archivée.'
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | RESTAURER UNE CANDIDATURE
        |--------------------------------------------------------------------------
        */

        if ($action === 'restore_candidature') {

            $idCandidature =
                (int)(
                    $_POST['id_candidature']
                    ?? 0
                );

            if ($idCandidature <= 0) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Candidature invalide.'
                ], 400);
            }

            $candidature =
                getCandidatureAppartenant(
                    $pdo,
                    $idCandidature,
                    $idUtilisateur
                );

            if (!$candidature) {

                jsonResponse([
                    'success' => false,
                    'message' =>
                        'Candidature introuvable.'
                ], 404);
            }

            $stmt = $pdo->prepare("
                UPDATE candidatures

                SET archive = 0

                WHERE id_candidature = ?
                  AND id_utilisateur = ?
            ");

            $stmt->execute([
                $idCandidature,
                $idUtilisateur
            ]);

            jsonResponse([
                'success' => true,
                'message' =>
                    'Candidature restaurée.'
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | VÉRIFICATION DES MISES À JOUR
        |--------------------------------------------------------------------------
        */

        if ($action === 'check_updates') {

            $depuis = trim(
                (string)(
                    $_POST['depuis']
                    ?? ''
                )
            );

            if ($depuis === '') {

                $depuis =
                    date('Y-m-d H:i:s');
            }

            $stmt = $pdo->prepare("
                SELECT DISTINCT

                    c.id_candidature,
                    c.updated_at

                FROM candidatures c

                LEFT JOIN historique_statuts_candidatures h
                    ON h.id_candidature = c.id_candidature

                WHERE c.id_utilisateur = ?

                  AND (
                      c.updated_at > ?
                      OR h.created_at > ?
                  )

                ORDER BY c.updated_at DESC
            ");

            $stmt->execute([
                $idUtilisateur,
                $depuis,
                $depuis
            ]);

            $updates =
                $stmt->fetchAll(
                    PDO::FETCH_ASSOC
                );

            $ids = [];

            foreach ($updates as $update) {

                $ids[] =
                    (int)$update[
                        'id_candidature'
                    ];
            }

            jsonResponse([
                'success' => true,

                'ids' =>
                    array_values(
                        array_unique($ids)
                    ),

                'server_time' =>
                    date('Y-m-d H:i:s')
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | ACTION INCONNUE
        |--------------------------------------------------------------------------
        */

        jsonResponse([
            'success' => false,
            'message' =>
                'Action inconnue.'
        ], 400);

    } catch (Throwable $e) {

        error_log(
            '[CANDIDATURES] '
            . $e->getMessage()
            . ' | Fichier: '
            . $e->getFile()
            . ' | Ligne: '
            . $e->getLine()
        );

        jsonResponse([
            'success' => false,
            'message' =>
                $e->getMessage(),

            'debug_file' =>
                basename($e->getFile()),

            'debug_line' =>
                $e->getLine()
        ], 500);
    }
}

/*
|--------------------------------------------------------------------------
| URLS
|--------------------------------------------------------------------------
*/

$viewUrl =
    $_SERVER['REQUEST_URI'] ?? '';

$messagesUrl =
    $baseUrl
    . 'pages/candidat/views/messages.php';

?>

<!-- ====================================================================== -->
<!-- MODULE CANDIDATURES                                                     -->
<!-- ====================================================================== -->

<div
    id="candidaturesPage"
    class="ca-page"
    data-view-url="<?= htmlspecialchars(
        $viewUrl,
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
    data-messages-url="<?= htmlspecialchars(
        $messagesUrl,
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>

    <!-- ================================================================ -->
    <!-- EN-TÊTE                                                           -->
    <!-- ================================================================ -->

    <div class="ca-header">

        <div class="ca-header-left">

            <div class="ca-title-icon">
                <i class="fa-solid fa-file-signature"></i>
            </div>

            <div>

                <h1>
                    Mes candidatures
                </h1>

                <p>
                    Suivez l'évolution de vos candidatures
                    et consultez leurs détails.
                </p>

            </div>

        </div>

    </div>


    <!-- ================================================================ -->
    <!-- STATISTIQUES                                                      -->
    <!-- ================================================================ -->

    <div class="ca-stats">

        <div class="ca-stat-card">

            <div class="ca-stat-icon">
                <i class="fa-solid fa-paper-plane"></i>
            </div>

            <div class="ca-stat-content">

                <span
                    class="ca-stat-value"
                    id="statTotal"
                >
                    0
                </span>

                <span class="ca-stat-label">
                    Total
                </span>

            </div>

        </div>


        <div class="ca-stat-card">

            <div class="ca-stat-icon">
                <i class="fa-solid fa-hourglass-half"></i>
            </div>

            <div class="ca-stat-content">

                <span
                    class="ca-stat-value"
                    id="statEnCours"
                >
                    0
                </span>

                <span class="ca-stat-label">
                    En cours
                </span>

            </div>

        </div>


        <div class="ca-stat-card">

            <div class="ca-stat-icon">
                <i class="fa-solid fa-circle-check"></i>
            </div>

            <div class="ca-stat-content">

                <span
                    class="ca-stat-value"
                    id="statAcceptees"
                >
                    0
                </span>

                <span class="ca-stat-label">
                    Acceptées
                </span>

            </div>

        </div>


        <div class="ca-stat-card">

            <div class="ca-stat-icon">
                <i class="fa-solid fa-circle-xmark"></i>
            </div>

            <div class="ca-stat-content">

                <span
                    class="ca-stat-value"
                    id="statRefusees"
                >
                    0
                </span>

                <span class="ca-stat-label">
                    Refusées
                </span>

            </div>

        </div>

    </div>


    <!-- ================================================================ -->
    <!-- OUTILS                                                            -->
    <!-- ================================================================ -->

    <div class="ca-toolbar">

        <div class="ca-search">

            <i class="fa-solid fa-magnifying-glass"></i>

            <input
                type="search"
                id="candidaturesSearch"
                placeholder="Rechercher une candidature..."
                autocomplete="off"
            >

        </div>


        <div class="ca-sort">

            <label for="candidaturesSort">
                Trier
            </label>

            <select id="candidaturesSort">

                <option value="recent">
                    Plus récentes
                </option>

                <option value="oldest">
                    Plus anciennes
                </option>

                <option value="company">
                    Entreprise
                </option>

                <option value="status">
                    Statut
                </option>

            </select>

        </div>

    </div>


    <!-- ================================================================ -->
    <!-- FILTRES                                                           -->
    <!-- ================================================================ -->

    <div
        class="ca-filters"
        id="candidaturesFilters"
    >

        <button
            type="button"
            class="ca-filter active"
            data-filter="all"
        >
            Toutes
            <span id="countAll">
                0
            </span>
        </button>


        <button
            type="button"
            class="ca-filter"
            data-filter="en_cours"
        >
            En cours
            <span id="countEnCours">
                0
            </span>
        </button>


        <button
            type="button"
            class="ca-filter"
            data-filter="acceptees"
        >
            Acceptées
            <span id="countAcceptees">
                0
            </span>
        </button>


        <button
            type="button"
            class="ca-filter"
            data-filter="refusees"
        >
            Refusées
            <span id="countRefusees">
                0
            </span>
        </button>


        <button
            type="button"
            class="ca-filter"
            data-filter="retirees"
        >
            Retirées
            <span id="countRetirees">
                0
            </span>
        </button>


        <button
            type="button"
            class="ca-filter"
            data-filter="archivees"
        >
            Archivées
            <span id="countArchivees">
                0
            </span>
        </button>

    </div>


    <!-- ================================================================ -->
    <!-- LISTE DES CANDIDATURES                                           -->
    <!-- ================================================================ -->

    <section class="ca-list-panel">

        <div class="ca-list-header">

            <div>

                <h2>
                    Candidatures
                </h2>

                <span id="candidaturesResultCount">
                    0 candidature
                </span>

            </div>

        </div>


        <div
            id="candidaturesList"
            class="ca-list"
        >

            <div class="ca-loading">

                <div class="ca-spinner"></div>

                <span>
                    Chargement des candidatures...
                </span>

            </div>

        </div>


        <div
            id="candidaturesEmpty"
            class="ca-empty"
            hidden
        >

            <div class="ca-empty-icon">
                <i class="fa-regular fa-folder-open"></i>
            </div>

            <h3>
                Aucune candidature
            </h3>

            <p>
                Vous n'avez pas encore de candidature
                correspondant à ce filtre.
            </p>

        </div>

    </section>


    <!-- ================================================================ -->
    <!-- MODAL CONFIRMATION RETRAIT                                        -->
    <!-- ================================================================ -->

    <div
        class="ca-modal"
        id="withdrawCandidatureModal"
        hidden
    >

        <div class="ca-modal-overlay"></div>

        <div class="ca-modal-dialog">

            <button
                type="button"
                class="ca-modal-close"
                data-close-modal
                aria-label="Fermer"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

            <div class="ca-modal-icon warning">
                <i class="fa-solid fa-triangle-exclamation"></i>
            </div>

            <h3>
                Retirer la candidature ?
            </h3>

            <p>
                Êtes-vous sûr de vouloir retirer cette candidature ?
                Cette action modifiera son statut.
            </p>

            <div class="ca-modal-actions">

                <button
                    type="button"
                    class="ca-btn ca-btn-secondary"
                    data-close-modal
                >
                    Annuler
                </button>

                <button
                    type="button"
                    class="ca-btn ca-btn-danger"
                    id="confirmWithdrawCandidature"
                >
                    Retirer la candidature
                </button>

            </div>

        </div>

    </div>


    <!-- ================================================================ -->
    <!-- MODAL ARCHIVAGE                                                   -->
    <!-- ================================================================ -->

    <div
        class="ca-modal"
        id="archiveCandidatureModal"
        hidden
    >

        <div class="ca-modal-overlay"></div>

        <div class="ca-modal-dialog">

            <button
                type="button"
                class="ca-modal-close"
                data-close-modal
                aria-label="Fermer"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

            <div class="ca-modal-icon">
                <i class="fa-solid fa-box-archive"></i>
            </div>

            <h3>
                Archiver la candidature ?
            </h3>

            <p>
                Cette candidature sera déplacée dans vos
                candidatures archivées.
            </p>

            <div class="ca-modal-actions">

                <button
                    type="button"
                    class="ca-btn ca-btn-secondary"
                    data-close-modal
                >
                    Annuler
                </button>

                <button
                    type="button"
                    class="ca-btn ca-btn-primary"
                    id="confirmArchiveCandidature"
                >
                    Archiver
                </button>

            </div>

        </div>

    </div>


    <!-- ================================================================ -->
    <!-- TOAST                                                             -->
    <!-- ================================================================ -->

    <div
        id="candidaturesToast"
        class="ca-toast"
        hidden
    >

        <div class="ca-toast-icon">

            <i class="fa-solid fa-circle-check"></i>

        </div>

        <div class="ca-toast-content">

            <strong id="candidaturesToastTitle">
                Information
            </strong>

            <span id="candidaturesToastMessage"></span>

        </div>

        <button
            type="button"
            class="ca-toast-close"
            aria-label="Fermer"
        >
            <i class="fa-solid fa-xmark"></i>
        </button>

    </div>

</div>


<!-- ====================================================================== -->
<!-- CSS                                                                    -->
<!-- ====================================================================== -->

<link
    rel="stylesheet"
    href="<?= htmlspecialchars(
        $baseUrl . 'assets/css/candidat/candidatures.css',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>


<!-- ====================================================================== -->
<!-- JAVASCRIPT                                                             -->
<!-- ====================================================================== -->

<script
    src="<?= htmlspecialchars(
        $baseUrl . 'assets/js/candidat/candidatures.js',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
></script>