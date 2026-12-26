<?php
declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = (int)($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(401);
    exit('Utilisateur non authentifié.');
}

$baseUrl = defined('BASE_URL')
    ? BASE_URL
    : '/reseau/';

/*
|--------------------------------------------------------------------------
| Configuration des statuts
|--------------------------------------------------------------------------
*/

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
| Helpers JSON
|--------------------------------------------------------------------------
*/

function detailJsonResponse(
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


/*
|--------------------------------------------------------------------------
| Helpers métier
|--------------------------------------------------------------------------
*/

function detailLogoUrl(?string $logo): string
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

    return rtrim($baseUrl, '/') .
        '/' .
        ltrim($logo, '/');
}


function detailTimeAgoFr(?string $date): string
{
    if (!$date) {
        return '';
    }

    try {
        $created = new DateTime($date);
        $now = new DateTime();

        $diff = $now->diff($created);

        if ($diff->y > 0) {
            return 'Il y a ' .
                $diff->y .
                ' an' .
                ($diff->y > 1 ? 's' : '');
        }

        if ($diff->m > 0) {
            return 'Il y a ' .
                $diff->m .
                ' mois';
        }

        if ($diff->d > 0) {
            return 'Il y a ' .
                $diff->d .
                ' jour' .
                ($diff->d > 1 ? 's' : '');
        }

        if ($diff->h > 0) {
            return 'Il y a ' .
                $diff->h .
                ' heure' .
                ($diff->h > 1 ? 's' : '');
        }

        if ($diff->i > 0) {
            return 'Il y a ' .
                $diff->i .
                ' minute' .
                ($diff->i > 1 ? 's' : '');
        }

        return 'À l’instant';

    } catch (Throwable) {
        return '';
    }
}


function detailNiveauExperienceLabel(
    ?string $niveau
): string {
    return match ($niveau) {
        'debutant'      => 'Débutant',
        'junior'        => 'Junior',
        'intermediaire' => 'Intermédiaire',
        'senior'        => 'Senior',
        'expert'        => 'Expert',
        default         => 'Non précisé'
    };
}


function detailTypeContratLabel(
    ?string $type
): string {
    return match ($type) {
        'cdi'           => 'CDI',
        'cdd'           => 'CDD',
        'stage'         => 'Stage',
        'freelance'     => 'Freelance',
        'temps_partiel' => 'Temps partiel',
        default         => 'Non précisé'
    };
}


function detailGetCandidatureAppartenant(
    PDO $pdo,
    int $idCandidature,
    int $idUtilisateur
): ?array {
    $stmt = $pdo->prepare("
        SELECT
            c.*
        FROM candidatures c

        INNER JOIN postes_offre p
            ON p.id_poste = c.id_poste
           AND p.id_offre = c.id_offre

        WHERE c.id_candidature = ?
          AND c.id_utilisateur = ?

        LIMIT 1
    ");

    $stmt->execute([
        $idCandidature,
        $idUtilisateur
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row ?: null;
}


/*
|--------------------------------------------------------------------------
| AJAX — DÉTAIL D'UNE CANDIDATURE
|--------------------------------------------------------------------------
*/

$idCandidature = (int)(
    $_POST['id_candidature']
    ?? $_GET['id_candidature']
    ?? 0
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = trim(
        (string)($_POST['action'] ?? '')
    );

    if ($action === 'get_candidature_detail') {

        $candidature = detailGetCandidatureAppartenant(
            $pdo,
            $idCandidature,
            $idUtilisateur
        );

        if (!$candidature) {
            detailJsonResponse([
                'success' => false,
                'message' => 'Candidature introuvable.'
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | Offre + Poste + Entreprise + Recruteur
        |--------------------------------------------------------------------------
        */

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

                p.titre_poste,
                p.description AS poste_description,
                p.profil_recherche AS poste_profil_recherche,
                p.niveau_experience AS poste_niveau_experience,
                p.nombre_de_candidats_voulus,

                o.titre AS offre_titre,
                o.description AS offre_description,
                o.missions,
                o.profil_recherche AS offre_profil_recherche,
                o.avantages,
                o.lieu,
                o.type_contrat,
                o.niveau_experience AS offre_niveau_experience,
                o.date_publication,
                o.date_limite,
                o.statut AS offre_statut,
                o.teletravail,

                e.id_entreprise,
                e.nom AS entreprise_nom,
                e.logo AS entreprise_logo,
                e.secteur AS entreprise_secteur,
                e.adresse AS entreprise_adresse,
                e.telephone AS entreprise_telephone,
                e.email AS entreprise_email,
                e.description AS entreprise_description,
                e.site_web AS entreprise_site_web,

                u.id_utilisateur AS recruteur_id,
                u.nom AS recruteur_nom,
                u.prenom AS recruteur_prenom,
                u.email AS recruteur_email

            FROM candidatures c

            INNER JOIN postes_offre p
                ON p.id_poste = c.id_poste
               AND p.id_offre = c.id_offre

            INNER JOIN offres_emploi o
                ON o.id_offre = c.id_offre

            INNER JOIN entreprises e
                ON e.id_entreprise = o.id_entreprise

            LEFT JOIN utilisateurs u
                ON u.id_utilisateur = o.id_createur

            WHERE c.id_candidature = ?
              AND c.id_utilisateur = ?

            LIMIT 1
        ");

        $stmt->execute([
            $idCandidature,
            $idUtilisateur
        ]);

        $detail = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$detail) {
            detailJsonResponse([
                'success' => false,
                'message' =>
                    'Impossible de charger les détails.'
            ], 404);
        }

        /*
        |--------------------------------------------------------------------------
        | Historique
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

        $stmt->execute([
            $idCandidature
        ]);

        $historique = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        $timeline = [];

        foreach ($historique as $item) {

            $statut = (string)$item['statut'];

            $timeline[] = [
                'id_historique' =>
                    (int)$item['id_historique'],

                'statut' =>
                    $statut,

                'label' =>
                    $statusLabels[$statut]
                    ?? ucfirst($statut),

                'commentaire' =>
                    $item['commentaire'],

                'created_at' =>
                    $item['created_at'],

                'temps_ecoule' =>
                    detailTimeAgoFr(
                        $item['created_at']
                    ),

                'termine' =>
                    true
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Si aucun historique n'existe
        |--------------------------------------------------------------------------
        */

        if (!$timeline) {

            $statut = (string)$detail['statut'];

            $timeline[] = [
                'id_historique' => null,
                'statut' => $statut,
                'label' =>
                    $statusLabels[$statut]
                    ?? ucfirst($statut),
                'commentaire' => null,
                'created_at' =>
                    $detail['date_candidature'],
                'temps_ecoule' =>
                    detailTimeAgoFr(
                        $detail['date_candidature']
                    ),
                'termine' => true
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Documents attachés à la candidature
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                cd.id_candidature_document,
                cd.type_document,

                d.id_document,
                d.nom_fichier,
                d.chemin_fichier,
                d.taille_fichier,
                d.extension_fichier,
                d.created_at

            FROM candidature_documents cd

            INNER JOIN documents_utilisateur d
                ON d.id_document = cd.id_document

            WHERE cd.id_candidature = ?
              AND d.id_utilisateur = ?

            ORDER BY cd.created_at ASC
        ");

        $stmt->execute([
            $idCandidature,
            $idUtilisateur
        ]);

        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($documents as &$document) {

            $document['id_candidature_document']
                = (int)$document['id_candidature_document'];

            $document['id_document']
                = (int)$document['id_document'];

            $document['taille_fichier']
                = $document['taille_fichier'] !== null
                    ? (int)$document['taille_fichier']
                    : null;
        }

        unset($document);

        /*
        |--------------------------------------------------------------------------
        | Documents requis pour le poste
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                id_offre_document,
                id_poste,
                type_document,
                obligatoire,
                ordre
            FROM offre_documents_requis
            WHERE id_poste = ?
            ORDER BY ordre ASC, id_offre_document ASC
        ");

        $stmt->execute([
            (int)$detail['id_poste']
        ]);

        $documentsRequis = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        foreach ($documentsRequis as &$documentRequis) {

            $documentRequis['id_offre_document']
                = (int)$documentRequis['id_offre_document'];

            $documentRequis['id_poste']
                = (int)$documentRequis['id_poste'];

            $documentRequis['obligatoire']
                = (bool)$documentRequis['obligatoire'];

            $documentRequis['ordre']
                = (int)$documentRequis['ordre'];
        }

        unset($documentRequis);

        /*
        |--------------------------------------------------------------------------
        | Compétences demandées par le poste
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                c.id_competence,
                c.nom_competence AS nom_competence

            FROM offre_competences oc

            INNER JOIN competences c
                ON c.id_competence = oc.id_competence

            WHERE oc.id_poste = ?

            ORDER BY c.nom_competence ASC
        ");

        $stmt->execute([
            (int)$detail['id_poste']
        ]);

        $competences = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        foreach ($competences as &$competence) {

            $competence['id_competence']
                = (int)$competence['id_competence'];
        }

        unset($competence);

        /*
        |--------------------------------------------------------------------------
        | Compétences du candidat
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                c.id_competence,
                c.nom_competence

            FROM utilisateur_competence uc

            INNER JOIN competences c
                ON c.id_competence = uc.id_competence

            WHERE uc.id_utilisateur = ?

            ORDER BY c.nom_competence ASC
        ");

        $stmt->execute([
            $idUtilisateur
        ]);

        $competencesCandidat = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        /*
        |--------------------------------------------------------------------------
        | Étapes futures
        |--------------------------------------------------------------------------
        */

        $currentStatus = (string)$detail['statut'];

        $statusOrder = [
            'en_attente',
            'consultee',
            'en_etude',
            'preselection',
            'entretien',
            'test_technique',
            'negociation',
            'acceptee'
        ];

        $currentIndex = array_search(
            $currentStatus,
            $statusOrder,
            true
        );

        $etapesFutures = [];

        if ($currentIndex !== false) {

            for (
                $i = $currentIndex + 1;
                $i < count($statusOrder);
                $i++
            ) {

                $nextStatus = $statusOrder[$i];

                $etapesFutures[] = [
                    'statut' => $nextStatus,
                    'label'  => $statusLabels[$nextStatus]
                        ?? ucfirst($nextStatus)
                ];
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Commentaire recruteur
        |--------------------------------------------------------------------------
        */

        $commentaireRecruteur = null;

        for (
            $i = count($historique) - 1;
            $i >= 0;
            $i--
        ) {

            if (
                !empty($historique[$i]['commentaire'])
            ) {
                $commentaireRecruteur =
                    $historique[$i]['commentaire'];

                break;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Conversation avec le recruteur
        |--------------------------------------------------------------------------
        */

        $conversation = null;

        if (!empty($detail['recruteur_id'])) {

            $stmt = $pdo->prepare("
                SELECT
                    c.id_conversation

                FROM conversations c

                INNER JOIN participants_conversation pc1
                    ON pc1.id_conversation = c.id_conversation
                   AND pc1.id_utilisateur = ?

                INNER JOIN participants_conversation pc2
                    ON pc2.id_conversation = c.id_conversation
                   AND pc2.id_utilisateur = ?

                WHERE c.type_conversation = 'privee'

                LIMIT 1
            ");

            $stmt->execute([
                $idUtilisateur,
                (int)$detail['recruteur_id']
            ]);

            $conversation = $stmt->fetch(
                PDO::FETCH_ASSOC
            ) ?: null;
        }

        /*
        |--------------------------------------------------------------------------
        | Suggestions
        |
        | On exclut les POSTES déjà candidats,
        | et non uniquement les offres.
        |--------------------------------------------------------------------------
        */

        $stmt = $pdo->prepare("
            SELECT
                o.id_offre,
                p.id_poste,

                p.titre_poste AS titre,
                o.titre AS titre_offre,

                o.lieu,
                o.type_contrat,
                p.niveau_experience,

                e.id_entreprise,
                e.nom AS entreprise_nom,
                e.logo AS entreprise_logo

            FROM postes_offre p

            INNER JOIN offres_emploi o
                ON o.id_offre = p.id_offre

            INNER JOIN entreprises e
                ON e.id_entreprise = o.id_entreprise

            WHERE o.statut = 'active'
              AND o.date_limite >= CURDATE()

              AND NOT EXISTS (
                  SELECT 1
                  FROM candidatures cx
                  WHERE cx.id_poste = p.id_poste
                    AND cx.id_utilisateur = ?
              )

              AND p.id_poste <> ?

            ORDER BY o.date_publication DESC

            LIMIT 6
        ");

        $stmt->execute([
            $idUtilisateur,
            (int)$detail['id_poste']
        ]);

        $suggestions = $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );

        foreach ($suggestions as &$suggestion) {

            $suggestion['id_offre']
                = (int)$suggestion['id_offre'];

            $suggestion['id_poste']
                = (int)$suggestion['id_poste'];

            $suggestion['id_entreprise']
                = (int)$suggestion['id_entreprise'];

            $suggestion['entreprise_logo']
                = detailLogoUrl(
                    $suggestion['entreprise_logo'] ?? null
                );

            $suggestion['niveau_experience_label']
                = detailNiveauExperienceLabel(
                    $suggestion['niveau_experience']
                );

            $suggestion['type_contrat_label']
                = detailTypeContratLabel(
                    $suggestion['type_contrat']
                );
        }

        unset($suggestion);

        /*
        |--------------------------------------------------------------------------
        | Permissions sur la candidature
        |--------------------------------------------------------------------------
        */

        $statut = (string)$detail['statut'];

        $peutRetirer = (
            !$detail['archive']
            && in_array(
                $statut,
                $activeStatuses,
                true
            )
        );

        $peutArchiver = (
            !$detail['archive']
            && in_array(
                $statut,
                $terminalStatuses,
                true
            )
        );

        $peutRestaurer = (
            (bool)$detail['archive']
        );

        /*
        |--------------------------------------------------------------------------
        | Réponse JSON
        |--------------------------------------------------------------------------
        */

        detailJsonResponse([

            'success' => true,

            'candidature' => [

                'id_candidature' =>
                    (int)$detail['id_candidature'],

                'id_offre' =>
                    (int)$detail['id_offre'],

                'id_poste' =>
                    (int)$detail['id_poste'],

                'lettre_motivation' =>
                    $detail['lettre_motivation'],

                'statut' =>
                    $statut,

                'statut_label' =>
                    $statusLabels[$statut]
                    ?? ucfirst($statut),

                'archive' =>
                    (bool)$detail['archive'],

                'score_candidature' =>
                    $detail['score_candidature'] !== null
                        ? (int)$detail['score_candidature']
                        : null,

                'source' =>
                    $detail['source'],

                'date_candidature' =>
                    $detail['date_candidature'],

                'updated_at' =>
                    $detail['updated_at']
            ],

            'offre' => [

                'id_offre' =>
                    (int)$detail['id_offre'],

                'id_poste' =>
                    (int)$detail['id_poste'],

                'titre' =>
                    $detail['titre_poste'],

                'titre_poste' =>
                    $detail['titre_poste'],

                'titre_offre' =>
                    $detail['offre_titre'],

                'description' =>
                    $detail['offre_description'],

                'missions' =>
                    $detail['missions'],

                'profil_recherche' =>
                    $detail['poste_profil_recherche']
                    ?: $detail['offre_profil_recherche'],

                'avantages' =>
                    $detail['avantages'],

                'lieu' =>
                    $detail['lieu'],

                'type_contrat' =>
                    $detail['type_contrat'],

                'type_contrat_label' =>
                    detailTypeContratLabel(
                        $detail['type_contrat']
                    ),

                'niveau_experience' =>
                    $detail['poste_niveau_experience'],

                'niveau_experience_label' =>
                    detailNiveauExperienceLabel(
                        $detail['poste_niveau_experience']
                    ),

                'date_publication' =>
                    $detail['date_publication'],

                'date_limite' =>
                    $detail['date_limite'],

                'statut' =>
                    $detail['offre_statut'],

                'teletravail' =>
                    (bool)$detail['teletravail']
            ],

            'poste' => [

                'id_poste' =>
                    (int)$detail['id_poste'],

                'titre' =>
                    $detail['titre_poste'],

                'description' =>
                    $detail['poste_description'],

                'profil_recherche' =>
                    $detail['poste_profil_recherche'],

                'niveau_experience' =>
                    $detail['poste_niveau_experience'],

                'niveau_experience_label' =>
                    detailNiveauExperienceLabel(
                        $detail['poste_niveau_experience']
                    ),

                'nombre_de_candidats_voulus' =>
                    (int)$detail['nombre_de_candidats_voulus']
            ],

            'entreprise' => [

                'id_entreprise' =>
                    (int)$detail['id_entreprise'],

                'nom' =>
                    $detail['entreprise_nom'],

                'logo' =>
                    detailLogoUrl(
                        $detail['entreprise_logo'] ?? null
                    ),

                'secteur' =>
                    $detail['entreprise_secteur'],

                'adresse' =>
                    $detail['entreprise_adresse'],

                'telephone' =>
                    $detail['entreprise_telephone'],

                'email' =>
                    $detail['entreprise_email'],

                'description' =>
                    $detail['entreprise_description'],

                'site_web' =>
                    $detail['entreprise_site_web']
            ],

            'recruteur' =>
                $detail['recruteur_id']
                    ? [

                        'id_utilisateur' =>
                            (int)$detail['recruteur_id'],

                        'nom' =>
                            $detail['recruteur_nom'],

                        'prenom' =>
                            $detail['recruteur_prenom'],

                        'email' =>
                            $detail['recruteur_email']
                    ]
                    : null,

            'timeline' =>
                $timeline,

            'etapes_futures' =>
                $etapesFutures,

            'commentaire_recruteur' =>
                $commentaireRecruteur,

            'documents' =>
                $documents,

            'documents_requis' =>
                $documentsRequis,

            'competences' =>
                $competences,

            'competences_candidat' =>
                $competencesCandidat,

            'conversation' =>
                $conversation
                    ? [
                        'id_conversation' =>
                            (int)$conversation['id_conversation']
                    ]
                    : null,

            'suggestions' =>
                $suggestions,

            'peut_retirer' =>
                $peutRetirer,

            'peut_archiver' =>
                $peutArchiver,

            'peut_restaurer' =>
                $peutRestaurer
        ]);
    }
}

?>

<link
    rel="stylesheet"
    href="<?= $baseUrl ?>assets/css/candidat/detail_candidature.css"
>

<section
    class="ca-page ca-detail-page"
    id="detailCandidaturePage"
    data-id-candidature="<?= $idCandidature ?>"
    data-candidatures-action-url="<?= htmlspecialchars(
        $baseUrl . 'pages/candidat/views/candidatures.php',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>
    <div
        class="ca-detail-content"
        id="detailCandidatureContent"
    >
        <div class="ca-detail-loading">
            Chargement de la candidature...
        </div>
    </div>
</section>

<div
    id="detailCandidatureToast"
    class="ca-toast"
    hidden
>
    <div class="ca-toast-icon">
        <i class="fa-solid fa-circle-check"></i>
    </div>

    <div class="ca-toast-content">

        <strong
            id="detailCandidatureToastTitle"
        >
            Information
        </strong>

        <span
            id="detailCandidatureToastMessage"
        ></span>

    </div>
</div>