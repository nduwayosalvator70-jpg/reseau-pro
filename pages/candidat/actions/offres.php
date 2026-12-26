<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = (int) (
    $user['id_utilisateur']
    ?? $user['id']
    ?? 0
);

if ($idUtilisateur <= 0) {

    http_response_code(401);

    header(
        'Content-Type: application/json; charset=utf-8'
    );

    echo json_encode(
        [
            'success' => false,
            'message' => 'Utilisateur non authentifié.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| RÉPONSE JSON
|--------------------------------------------------------------------------
*/

function offreJson(
    array $data,
    int $status = 200
): never {

    http_response_code($status);

    header(
        'Content-Type: application/json; charset=utf-8'
    );

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

    exit;
}


/*
|--------------------------------------------------------------------------
| HELPERS
|--------------------------------------------------------------------------
*/

function offreLogoUrl(
    ?string $logo
): string {

    if (!empty($logo)) {

        return BASE_URL
            . 'uploads/entreprises/'
            . $logo;
    }

    return BASE_URL
        . 'assets/images/default-company.png';
}


/*
|--------------------------------------------------------------------------
| LABEL DOCUMENT
|--------------------------------------------------------------------------
*/

function labelTypeDocument(
    string $type
): string {

    return match ($type) {

        'cv'
            => 'CV',

        'diplome'
            => 'Diplôme',

        'certificat_travail'
            => 'Certificat de travail',

        'attestation_stage'
            => 'Attestation de stage',

        'lettre_recommandation'
            => 'Lettre de recommandation',

        'carte_identite'
            => 'Carte d’identité / CNI',

        'autre'
            => 'Autre document',

        default
            => ucfirst(
                str_replace(
                    '_',
                    ' ',
                    $type
                )
            )
    };
}


/*
|--------------------------------------------------------------------------
| LABEL NIVEAU D'EXPÉRIENCE
|--------------------------------------------------------------------------
*/

function labelNiveauExperience(
    ?string $niveau
): string {

    return match ($niveau) {

        'debutant'
            => 'Débutant',

        'junior'
            => 'Junior',

        'intermediaire'
            => 'Intermédiaire',

        'senior'
            => 'Senior',

        'expert'
            => 'Expert',

        default
            => 'Non précisé'
    };
}


/*
|--------------------------------------------------------------------------
| BADGES OFFRE
|--------------------------------------------------------------------------
*/

function badgesOffreCandidat(
    array $offre,
    bool $dejaPostule,
    bool $dejaSauvegardee
): array {

    $badges = [];

    $publication = strtotime(
        (string) $offre['date_publication']
    );

    $limite = strtotime(
        (string) $offre['date_limite']
        . ' 23:59:59'
    );

    $maintenant = time();

    $joursDepuisPublication =
        (
            $maintenant
            - $publication
        ) / 86400;

    $heuresAvantLimite =
        (
            $limite
            - $maintenant
        ) / 3600;


    if ($joursDepuisPublication <= 7) {

        $badges[] = [
            'label' => 'Nouveau',
            'type'  => 'nouveau'
        ];
    }


    if (
        $heuresAvantLimite > 0
        && $heuresAvantLimite <= 48
    ) {

        $badges[] = [
            'label' => 'Expire bientôt',
            'type'  => 'urgent'
        ];
    }


    if (
        (int) $offre['teletravail'] === 1
    ) {

        $badges[] = [
            'label' => 'Télétravail',
            'type'  => 'teletravail'
        ];
    }


    if (
        ($offre['type_contrat'] ?? '')
        === 'stage'
    ) {

        $badges[] = [
            'label' => 'Stage',
            'type'  => 'stage'
        ];
    }


    if (
        ($offre['type_contrat'] ?? '')
        === 'freelance'
    ) {

        $badges[] = [
            'label' => 'Freelance',
            'type'  => 'freelance'
        ];
    }


    if ($dejaPostule) {

        $badges[] = [
            'label' => 'Déjà postulé',
            'type'  => 'postule'
        ];
    }


    if ($dejaSauvegardee) {

        $badges[] = [
            'label' => 'Sauvegardée',
            'type'  => 'sauvegardee'
        ];
    }


    return $badges;
}


/*
|--------------------------------------------------------------------------
| SCORE DE PERTINENCE
|--------------------------------------------------------------------------
|
| La pertinence est calculée à partir des POSTES.
|
*/

const OF_SCORE_WEIGHTS = [
    'competences' => 40,
    'titre'       => 20,
    'domaine'     => 10,
    'province'    => 10,
    'entreprise'  => 10
];

const OF_SCORE_MAX = 90;


/*
|--------------------------------------------------------------------------
| COMPÉTENCES D'UN POSTE
|--------------------------------------------------------------------------
*/

function recupererCompetencesPoste(
    PDO $pdo,
    int $idPoste
): array {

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

    $stmt->execute([
        $idPoste
    ]);

    return $stmt->fetchAll(
        PDO::FETCH_ASSOC
    );
}


/*
|--------------------------------------------------------------------------
| DOCUMENTS REQUIS D'UN POSTE
|--------------------------------------------------------------------------
*/

function recupererDocumentsPoste(
    PDO $pdo,
    int $idPoste
): array {

    $stmt = $pdo->prepare("
        SELECT
            id_offre_document,
            type_document,
            obligatoire,
            ordre
        FROM offre_documents_requis
        WHERE id_poste = ?
        ORDER BY
            ordre ASC,
            id_offre_document ASC
    ");

    $stmt->execute([
        $idPoste
    ]);

    $documents =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );


    /*
    |--------------------------------------------------------------------------
    | Si aucun document n'est configuré
    | le CV reste obligatoire par défaut.
    |--------------------------------------------------------------------------
    */

    if (empty($documents)) {

        $documents[] = [
            'id_offre_document' => null,
            'type_document'     => 'cv',
            'obligatoire'       => 1,
            'ordre'             => 0,
            'defaut'            => true
        ];
    }


    foreach ($documents as &$document) {

        $document['obligatoire'] =
            (int) $document['obligatoire']
            === 1;

        $document['label'] =
            labelTypeDocument(
                $document['type_document']
            );
    }

    unset($document);


    return $documents;
}


/*
|--------------------------------------------------------------------------
| RÉCUPÉRER LES POSTES D'UNE OFFRE
|--------------------------------------------------------------------------
*/

function recupererPostesOffre(
    PDO $pdo,
    int $idOffre,
    ?int $idUtilisateur = null
): array {

    $stmt = $pdo->prepare("
        SELECT
            id_poste,
            id_offre,
            titre_poste,
            nombre_de_candidats_voulus,
            description,
            profil_recherche,
            niveau_experience
        FROM postes_offre
        WHERE id_offre = ?
        ORDER BY id_poste ASC
    ");

    $stmt->execute([
        $idOffre
    ]);

    $postes =
        $stmt->fetchAll(
            PDO::FETCH_ASSOC
        );


    foreach ($postes as &$poste) {

        $idPoste =
            (int) $poste['id_poste'];


        $competences =
            recupererCompetencesPoste(
                $pdo,
                $idPoste
            );


        $competencesAffichage = [];


        $mesCompetences = [];


        if (
            $idUtilisateur !== null
            && $idUtilisateur > 0
        ) {

            $stmtCompetences =
                $pdo->prepare("
                    SELECT id_competence
                    FROM utilisateur_competence
                    WHERE id_utilisateur = ?
                ");

            $stmtCompetences->execute([
                $idUtilisateur
            ]);

            $mesCompetences =
                array_map(
                    'intval',
                    $stmtCompetences->fetchAll(
                        PDO::FETCH_COLUMN
                    )
                );
        }


        $nbPossedees = 0;


        foreach (
            $competences as $competence
        ) {

            $idCompetence =
                (int) $competence['id_competence'];

            $possede =
                in_array(
                    $idCompetence,
                    $mesCompetences,
                    true
                );

            if ($possede) {

                $nbPossedees++;
            }


            $competencesAffichage[] = [

                'id_competence' =>
                    $idCompetence,

                'nom' =>
                    $competence['nom_competence'],

                'possede' =>
                    $possede
            ];
        }


        $documents =
            recupererDocumentsPoste(
                $pdo,
                $idPoste
            );


        $dejaPostule = false;


        if (
            $idUtilisateur !== null
            && $idUtilisateur > 0
        ) {

            $stmtCandidature =
                $pdo->prepare("
                    SELECT id_candidature
                    FROM candidatures
                    WHERE id_poste = ?
                      AND id_utilisateur = ?
                    LIMIT 1
                ");

            $stmtCandidature->execute([
                $idPoste,
                $idUtilisateur
            ]);

            $dejaPostule =
                (bool) $stmtCandidature->fetchColumn();
        }


        $poste['id_poste'] =
            $idPoste;

        $poste['id_offre'] =
            (int) $poste['id_offre'];

        $poste['nombre_de_candidats_voulus'] =
            (int) $poste['nombre_de_candidats_voulus'];

        $poste['niveau_experience_label'] =
            labelNiveauExperience(
                $poste['niveau_experience']
            );

        $poste['competences'] =
            $competencesAffichage;

        $poste['nb_competences_possedees'] =
            $nbPossedees;

        $poste['nb_competences_demandees'] =
            count($competencesAffichage);

        $poste['documents_requis'] =
            $documents;

        $poste['deja_postule'] =
            $dejaPostule;
    }

    unset($poste);


    return $postes;
}


/*
|--------------------------------------------------------------------------
| PERTINENCE D'UNE OFFRE
|--------------------------------------------------------------------------
|
| On recherche le meilleur poste de la campagne.
|
*/

function calculerPertinence(
    PDO $pdo,
    array $offre,
    ?array $profil,
    ?string $province,
    array $competencesCandidat,
    array $entreprisesPassees
): int {

    $idOffre =
        (int) $offre['id_offre'];


    $postes =
        recupererPostesOffre(
            $pdo,
            $idOffre
        );


    if (empty($postes)) {

        return 0;
    }


    $meilleurScore = 0;


    foreach ($postes as $poste) {

        $score = 0;


        $competencesDemandees = [];


        foreach (
            ($poste['competences'] ?? [])
            as $competence
        ) {

            $competencesDemandees[] =
                (int) $competence['id_competence'];
        }


        if (!empty($competencesDemandees)) {

            $communes =
                array_intersect(
                    $competencesDemandees,
                    $competencesCandidat
                );

            $score += (
                count($communes)
                / count($competencesDemandees)
            )
            * OF_SCORE_WEIGHTS['competences'];
        }


        if (
            $profil
            && !empty(
                $profil['titre_professionnel']
            )
            && !empty(
                $poste['titre_poste']
            )
        ) {

            $titreCandidat =
                mb_strtolower(
                    trim(
                        $profil[
                            'titre_professionnel'
                        ]
                    )
                );

            $titrePoste =
                mb_strtolower(
                    trim(
                        $poste['titre_poste']
                    )
                );


            if (
                $titreCandidat === $titrePoste
            ) {

                $score +=
                    OF_SCORE_WEIGHTS['titre'];

            } elseif (
                str_contains(
                    $titrePoste,
                    $titreCandidat
                )
                ||
                str_contains(
                    $titreCandidat,
                    $titrePoste
                )
            ) {

                $score +=
                    OF_SCORE_WEIGHTS['titre']
                    * 0.6;
            }
        }


        if (
            $profil
            && !empty(
                $profil['titre_professionnel']
            )
            && !empty(
                $offre['secteur']
            )
        ) {

            $titre =
                mb_strtolower(
                    $profil[
                        'titre_professionnel'
                    ]
                );

            $secteur =
                mb_strtolower(
                    $offre['secteur']
                );


            if (
                str_contains(
                    $titre,
                    $secteur
                )
                ||
                str_contains(
                    $secteur,
                    $titre
                )
            ) {

                $score +=
                    OF_SCORE_WEIGHTS['domaine'];
            }
        }


        if (
            $province
            && !empty(
                $offre['lieu']
            )
            && stripos(
                $offre['lieu'],
                $province
            ) !== false
        ) {

            $score +=
                OF_SCORE_WEIGHTS['province'];
        }


        if (
            !empty(
                $offre['entreprise_nom']
            )
        ) {

            $entreprise =
                mb_strtolower(
                    trim(
                        $offre['entreprise_nom']
                    )
                );


            if (
                in_array(
                    $entreprise,
                    $entreprisesPassees,
                    true
                )
            ) {

                $score +=
                    OF_SCORE_WEIGHTS['entreprise'];
            }
        }


        $scoreFinal =
            (int) round(
                min(
                    $score,
                    OF_SCORE_MAX
                )
                / OF_SCORE_MAX
                * 100
            );


        if (
            $scoreFinal > $meilleurScore
        ) {

            $meilleurScore =
                $scoreFinal;
        }
    }


    return $meilleurScore;
}


/*
|--------------------------------------------------------------------------
| LABEL PERTINENCE
|--------------------------------------------------------------------------
*/

function labelPertinenceOffre(
    int $score
): string {

    if ($score >= 85) {

        return 'Très pertinent';
    }

    if ($score >= 65) {

        return 'Bonne correspondance';
    }

    if ($score >= 40) {

        return 'Correspondance moyenne';
    }

    return 'Faible correspondance';
}


/*
|--------------------------------------------------------------------------
| RÉCUPÉRER UNE OFFRE
|--------------------------------------------------------------------------
*/

function recupererOffre(
    PDO $pdo,
    int $idOffre
): ?array {

    $stmt = $pdo->prepare("
        SELECT
            o.id_offre,
            o.id_entreprise,
            o.id_createur,
            o.titre,
            o.description,
            o.lieu,
            o.type_contrat,
            o.date_publication,
            o.date_limite,
            o.statut,
            o.teletravail,
            o.created_at,
            o.updated_at,

            e.nom AS entreprise_nom,
            e.logo AS entreprise_logo,
            e.secteur,
            e.description AS entreprise_description,
            e.site_web,
            e.annee_creation,
            e.adresse AS entreprise_adresse,
            e.id_utilisateur AS entreprise_id_utilisateur

        FROM offres_emploi o

        INNER JOIN entreprises e
            ON e.id_entreprise =
               o.id_entreprise

        WHERE o.id_offre = ?

        LIMIT 1
    ");

    $stmt->execute([
        $idOffre
    ]);

    $offre =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        );

    return $offre ?: null;
}


/*
|--------------------------------------------------------------------------
| RÉCUPÉRER LE PROFIL DU CANDIDAT
|--------------------------------------------------------------------------
*/

function recupererContexteCandidat(
    PDO $pdo,
    int $idUtilisateur
): array {

    $stmt = $pdo->prepare("
        SELECT titre_professionnel
        FROM profils
        WHERE id_utilisateur = ?
        LIMIT 1
    ");

    $stmt->execute([
        $idUtilisateur
    ]);

    $profil =
        $stmt->fetch(
            PDO::FETCH_ASSOC
        ) ?: null;


    $stmt = $pdo->prepare("
        SELECT province
        FROM adresses
        WHERE id_utilisateur = ?
        LIMIT 1
    ");

    $stmt->execute([
        $idUtilisateur
    ]);

    $province =
        $stmt->fetchColumn()
        ?: null;


    $stmt = $pdo->prepare("
        SELECT id_competence
        FROM utilisateur_competence
        WHERE id_utilisateur = ?
    ");

    $stmt->execute([
        $idUtilisateur
    ]);

    $competences =
        array_map(
            'intval',
            $stmt->fetchAll(
                PDO::FETCH_COLUMN
            )
        );


    $stmt = $pdo->prepare("
        SELECT DISTINCT
            LOWER(TRIM(entreprise))
        FROM experiences
        WHERE id_utilisateur = ?
          AND entreprise IS NOT NULL
          AND entreprise <> ''
    ");

    $stmt->execute([
        $idUtilisateur
    ]);

    $entreprises =
        $stmt->fetchAll(
            PDO::FETCH_COLUMN
        );


    return [

        'profil' =>
            $profil,

        'province' =>
            $province,

        'competences' =>
            $competences,

        'entreprises' =>
            $entreprises
    ];
}


/*
|--------------------------------------------------------------------------
| UPLOAD DE NOUVEAUX DOCUMENTS PENDANT LA CANDIDATURE
|--------------------------------------------------------------------------
|
| Mêmes règles que "Mes documents"
| (pages/candidat/actions/mes_documents.php) : extensions autorisées,
| taille max, vérification MIME réelle, arborescence de stockage,
| nommage sécurisé.
|--------------------------------------------------------------------------
*/

const OF_UPLOAD_MAX_SIZE = 5 * 1024 * 1024; // 5 Mo

const OF_UPLOAD_ALLOWED_EXTENSIONS = ['pdf', 'doc', 'docx'];

const OF_UPLOAD_ALLOWED_MIME_TYPES = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
];

const OF_UPLOAD_ERROR_MESSAGES = [
    UPLOAD_ERR_INI_SIZE   => 'Le fichier dépasse la taille autorisée par le serveur.',
    UPLOAD_ERR_FORM_SIZE  => 'Le fichier est trop volumineux.',
    UPLOAD_ERR_PARTIAL    => 'Le fichier a été envoyé partiellement.',
    UPLOAD_ERR_NO_FILE    => 'Aucun fichier sélectionné.',
    UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant.',
    UPLOAD_ERR_CANT_WRITE => 'Impossible d’écrire le fichier.',
    UPLOAD_ERR_EXTENSION  => 'L’upload a été bloqué par une extension serveur.'
];


/*
|--------------------------------------------------------------------------
| Chemins de stockage (identique à Mes documents)
|--------------------------------------------------------------------------
*/

function ofUploadDirectories(
    int $idUtilisateur
): array {

    $relative =
        'uploads/documents_utilisateur/'
        . $idUtilisateur
        . '/';

    $absolute =
        dirname(__DIR__, 3)
        . '/'
        . $relative;

    return [$relative, $absolute];
}


/*
|--------------------------------------------------------------------------
| Nom de fichier sécurisé (identique à Mes documents)
|--------------------------------------------------------------------------
*/

function ofGenererNomFichierSecurise(
    int $idUtilisateur,
    string $extension
): string {

    try {
        $randomPart = bin2hex(random_bytes(12));
    } catch (Throwable $e) {
        $randomPart = uniqid('', true);
    }

    return 'document_'
        . $idUtilisateur
        . '_'
        . $randomPart
        . '.'
        . $extension;
}


/*
|--------------------------------------------------------------------------
| Normalise $_FILES['new_documents'] en un tableau [type => entrée]
|--------------------------------------------------------------------------
|
| Ignore les types pour lesquels aucun fichier n'a réellement été
| fourni (UPLOAD_ERR_NO_FILE), pour ne pas les confondre avec une
| tentative d'upload ratée.
|--------------------------------------------------------------------------
*/

function ofNormaliserNouveauxFichiers(
    array $filesNewDocuments
): array {

    $normalises = [];

    $names = $filesNewDocuments['name'] ?? [];

    if (!is_array($names)) {
        return $normalises;
    }

    foreach ($names as $type => $name) {

        $type = trim((string) $type);

        if ($type === '') {
            continue;
        }

        $errorCode = (int) (
            $filesNewDocuments['error'][$type]
            ?? UPLOAD_ERR_NO_FILE
        );

        if ($errorCode === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        $normalises[$type] = [
            'name'     => $filesNewDocuments['name'][$type]     ?? '',
            'tmp_name' => $filesNewDocuments['tmp_name'][$type] ?? '',
            'error'    => $errorCode,
            'size'     => $filesNewDocuments['size'][$type]     ?? 0
        ];
    }

    return $normalises;
}


/*
|--------------------------------------------------------------------------
| Valide un fichier uploadé pour un type de document donné
|--------------------------------------------------------------------------
|
| Lève une RuntimeException avec un message clair en cas de problème.
| N'effectue AUCUN déplacement de fichier (validation pure).
|--------------------------------------------------------------------------
*/

function ofValiderNouveauDocument(
    string $type,
    array $fileEntry
): array {

    $errorCode = (int) (
        $fileEntry['error']
        ?? UPLOAD_ERR_NO_FILE
    );

    if ($errorCode !== UPLOAD_ERR_OK) {

        throw new RuntimeException(
            'Le document « '
            . labelTypeDocument($type)
            . ' » : '
            . (
                OF_UPLOAD_ERROR_MESSAGES[$errorCode]
                ?? 'Erreur lors de l’envoi du fichier.'
            )
        );
    }

    $fileSize = (int) ($fileEntry['size'] ?? 0);

    if ($fileSize <= 0) {

        throw new RuntimeException(
            'Le document « '
            . labelTypeDocument($type)
            . ' » est vide.'
        );
    }

    if ($fileSize > OF_UPLOAD_MAX_SIZE) {

        throw new RuntimeException(
            'Le document « '
            . labelTypeDocument($type)
            . ' » ne doit pas dépasser 5 Mo.'
        );
    }

    $originalName = basename(
        (string) ($fileEntry['name'] ?? 'document')
    );

    $extension = strtolower(
        pathinfo($originalName, PATHINFO_EXTENSION)
    );

    if (!in_array($extension, OF_UPLOAD_ALLOWED_EXTENSIONS, true)) {

        throw new RuntimeException(
            'Le document « '
            . labelTypeDocument($type)
            . ' » doit être au format PDF, DOC ou DOCX.'
        );
    }

    $tmpName = (string) ($fileEntry['tmp_name'] ?? '');

    if ($tmpName === '' || !is_uploaded_file($tmpName)) {

        throw new RuntimeException(
            'Le document « '
            . labelTypeDocument($type)
            . ' » n’a pas pu être reçu correctement.'
        );
    }

    if (!class_exists('finfo')) {

        throw new RuntimeException(
            'La vérification du fichier n’est pas disponible sur ce serveur.'
        );
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mimeType = $finfo->file($tmpName);

    if (!in_array($mimeType, OF_UPLOAD_ALLOWED_MIME_TYPES, true)) {

        throw new RuntimeException(
            'Le contenu du document « '
            . labelTypeDocument($type)
            . ' » ne correspond pas à un format autorisé.'
        );
    }

    return [
        'type_document' => $type,
        'nom_fichier'   => $originalName,
        'extension'     => $extension,
        'taille'        => $fileSize,
        'tmp_name'      => $tmpName
    ];
}


/*
|--------------------------------------------------------------------------
| HELPERS NOTIFICATIONS
|--------------------------------------------------------------------------
*/

/**
 * Retourne le nom affiché d'un utilisateur (pour les notifications).
 */
function nomUtilisateur(
    PDO $pdo,
    int $idUtilisateur
): string {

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
 * Insère une notification côté PHP.
 *
 * Règles :
 *  - Ignorée si destinataire ou émetteur invalide.
 *  - Ignorée si l'on se notifie soi-même.
 *  - Titre tronqué à 150 caractères (contrainte BDD).
 *  - À appeler dans une transaction.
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
 * Résout le destinataire d'une notification de candidature :
 *   1. offres_emploi.id_createur              (recruteur auteur de l'offre)
 *   2. entreprises.id_utilisateur             (propriétaire de l'entreprise)
 *   → 0 si aucun des deux
 */
function getRecruteurPourOffre(
    PDO $pdo,
    int $idOffre
): int {

    $stmt = $pdo->prepare("
        SELECT
            o.id_createur,
            e.id_utilisateur AS entreprise_id_utilisateur

        FROM offres_emploi o

        INNER JOIN entreprises e
            ON e.id_entreprise = o.id_entreprise

        WHERE o.id_offre = ?
        LIMIT 1
    ");

    $stmt->execute([$idOffre]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        return 0;
    }

    $idCreateur = (int) ($row['id_createur'] ?? 0);

    if ($idCreateur > 0) {
        return $idCreateur;
    }

    $idEntrepriseUtilisateur = (int) ($row['entreprise_id_utilisateur'] ?? 0);

    return $idEntrepriseUtilisateur > 0
        ? $idEntrepriseUtilisateur
        : 0;
}

/*
|--------------------------------------------------------------------------
| MÉTHODE HTTP
|--------------------------------------------------------------------------
*/

if (
    $_SERVER['REQUEST_METHOD']
    !== 'POST'
) {

    offreJson(
        [
            'success' => false,
            'message' =>
                'Méthode non autorisée.'
        ],
        405
    );
}


$action =
    trim(
        (string) (
            $_POST['action']
            ?? ''
        )
    );


try {


    /*
    |--------------------------------------------------------------------------
    | STATISTIQUES
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'get_stats'
    ) {

        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM offres_emploi
            WHERE statut = 'active'
              AND date_limite >= CURDATE()
        ");

        $offresDisponibles =
            (int) $stmt->fetchColumn();


        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM offres_emploi
            WHERE statut = 'active'
              AND date_limite >= CURDATE()
              AND date_publication >=
                  DATE_SUB(
                      NOW(),
                      INTERVAL 7 DAY
                  )
        ");

        $nouvellesOffres =
            (int) $stmt->fetchColumn();


        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM candidatures
            WHERE id_utilisateur = ?
        ");

        $stmt->execute([
            $idUtilisateur
        ]);

        $mesCandidatures =
            (int) $stmt->fetchColumn();


        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM offres_sauvegardees
            WHERE id_utilisateur = ?
        ");

        $stmt->execute([
            $idUtilisateur
        ]);

        $offresSauvegardees =
            (int) $stmt->fetchColumn();


        offreJson(
            [
                'success' => true,

                'stats' => [

                    'disponibles' =>
                        $offresDisponibles,

                    'nouvelles' =>
                        $nouvellesOffres,

                    'candidatures' =>
                        $mesCandidatures,

                    'sauvegardees' =>
                        $offresSauvegardees
                ]
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | LISTE DES OFFRES
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'get_offers'
    ) {

        $q =
            trim(
                (string) (
                    $_POST['q']
                    ?? ''
                )
            );

        $tri =
            trim(
                (string) (
                    $_POST['tri']
                    ?? 'pertinence'
                )
            );


        $province =
            trim(
                (string) (
                    $_POST['province']
                    ?? ''
                )
            );


        $commune =
            trim(
                (string) (
                    $_POST['commune']
                    ?? ''
                )
            );


        $entreprise =
            trim(
                (string) (
                    $_POST['entreprise']
                    ?? ''
                )
            );


        $secteur =
            trim(
                (string) (
                    $_POST['secteur']
                    ?? ''
                )
            );


        $typeContrat =
            trim(
                (string) (
                    $_POST['type_contrat']
                    ?? ''
                )
            );


        $niveauExperience =
            trim(
                (string) (
                    $_POST['niveau_experience']
                    ?? ''
                )
            );


        $teletravail =
            isset(
                $_POST['teletravail']
            )
            && $_POST['teletravail']
            === '1';


        $sql = "

            SELECT DISTINCT

                o.id_offre,
                o.id_entreprise,
                o.id_createur,
                o.titre,
                o.description,
                o.lieu,
                o.type_contrat,
                o.date_publication,
                o.date_limite,
                o.statut,
                o.teletravail,
                o.created_at,
                o.updated_at,

                e.nom AS entreprise_nom,
                e.logo AS entreprise_logo,
                e.secteur

            FROM offres_emploi o

            INNER JOIN entreprises e
                ON e.id_entreprise =
                   o.id_entreprise

            WHERE o.statut = 'active'

              AND o.date_limite >= CURDATE()
        ";


        $params = [];


        if (
            $q !== ''
        ) {

            $sql .= "

                AND (

                    o.titre LIKE ?

                    OR o.description LIKE ?

                    OR o.lieu LIKE ?

                    OR e.nom LIKE ?

                    OR e.secteur LIKE ?

                    OR EXISTS (

                        SELECT 1

                        FROM postes_offre po

                        WHERE po.id_offre =
                              o.id_offre

                          AND (

                              po.titre_poste LIKE ?

                              OR po.description LIKE ?

                              OR po.profil_recherche LIKE ?

                          )
                    )

                    OR EXISTS (

                        SELECT 1

                        FROM offre_competences oc

                        INNER JOIN competences c
                            ON c.id_competence =
                               oc.id_competence

                        INNER JOIN postes_offre po2
                            ON po2.id_poste =
                               oc.id_poste

                        WHERE po2.id_offre =
                              o.id_offre

                          AND c.nom_competence LIKE ?
                    )
                )
            ";


            $like =
                '%' . $q . '%';


            array_push(
                $params,

                $like,
                $like,
                $like,
                $like,
                $like,
                $like,
                $like,
                $like,
                $like
            );
        }


        if (
            $province !== ''
        ) {

            $sql .= "
                AND o.lieu LIKE ?
            ";

            $params[] =
                '%' . $province . '%';
        }


        if (
            $commune !== ''
        ) {

            $sql .= "
                AND o.lieu LIKE ?
            ";

            $params[] =
                '%' . $commune . '%';
        }


        if (
            $entreprise !== ''
        ) {

            $sql .= "
                AND e.nom LIKE ?
            ";

            $params[] =
                '%' . $entreprise . '%';
        }


        if (
            $secteur !== ''
        ) {

            $sql .= "
                AND e.secteur LIKE ?
            ";

            $params[] =
                '%' . $secteur . '%';
        }


        if (
            $typeContrat !== ''
        ) {

            $sql .= "
                AND o.type_contrat = ?
            ";

            $params[] =
                $typeContrat;
        }


        if (
            $niveauExperience !== ''
        ) {

            $sql .= "

                AND EXISTS (

                    SELECT 1

                    FROM postes_offre po_niveau

                    WHERE po_niveau.id_offre =
                          o.id_offre

                      AND po_niveau.niveau_experience = ?
                )
            ";

            $params[] =
                $niveauExperience;
        }


        if ($teletravail) {

            $sql .= "
                AND o.teletravail = 1
            ";
        }


        switch ($tri) {

            case 'date':

                $sql .= "
                    ORDER BY
                        o.date_publication DESC
                ";

                break;


            case 'limite':

                $sql .= "
                    ORDER BY
                        o.date_limite ASC
                ";

                break;


            default:

                $sql .= "
                    ORDER BY
                        o.date_publication DESC
                ";

                break;
        }


        $sql .= "
            LIMIT 100
        ";


        $stmt =
            $pdo->prepare($sql);

        $stmt->execute(
            $params
        );


        $offres =
            $stmt->fetchAll(
                PDO::FETCH_ASSOC
            );


        $contexte =
            recupererContexteCandidat(
                $pdo,
                $idUtilisateur
            );


        $profil =
            $contexte['profil'];

        $maProvince =
            $contexte['province'];

        $mesCompetencesIds =
            $contexte['competences'];

        $mesEntreprisesPassees =
            $contexte['entreprises'];


        $stmt = $pdo->prepare("
            SELECT DISTINCT id_offre
            FROM candidatures
            WHERE id_utilisateur = ?
        ");

        $stmt->execute([
            $idUtilisateur
        ]);

        $offresPostulees =
            array_flip(
                array_map(
                    'intval',
                    $stmt->fetchAll(
                        PDO::FETCH_COLUMN
                    )
                )
            );


        $stmt = $pdo->prepare("
            SELECT id_offre
            FROM offres_sauvegardees
            WHERE id_utilisateur = ?
        ");

        $stmt->execute([
            $idUtilisateur
        ]);

        $offresSauvegardees =
            array_flip(
                array_map(
                    'intval',
                    $stmt->fetchAll(
                        PDO::FETCH_COLUMN
                    )
                )
            );


        $resultats = [];


        foreach (
            $offres as $offre
        ) {

            $idOffre =
                (int) $offre['id_offre'];


            $dejaPostule =
                isset(
                    $offresPostulees[
                        $idOffre
                    ]
                );


            $dejaSauvegardee =
                isset(
                    $offresSauvegardees[
                        $idOffre
                    ]
                );


            $postes =
                recupererPostesOffre(
                    $pdo,
                    $idOffre,
                    $idUtilisateur
                );


            $pourcentage =
                calculerPertinence(
                    $pdo,
                    $offre,
                    $profil,
                    $maProvince,
                    $mesCompetencesIds,
                    $mesEntreprisesPassees
                );


            $resumePostes = [];


            foreach (
                $postes as $poste
            ) {

                $resumePostes[] = [

                    'id_poste' =>
                        (int)
                        $poste['id_poste'],

                    'titre_poste' =>
                        $poste['titre_poste'],

                    'nombre_de_candidats_voulus' =>
                        (int)
                        $poste[
                            'nombre_de_candidats_voulus'
                        ],

                    'niveau_experience' =>
                        $poste[
                            'niveau_experience'
                        ],

                    'niveau_experience_label' =>
                        $poste[
                            'niveau_experience_label'
                        ],

                    'deja_postule' =>
                        (bool)
                        $poste[
                            'deja_postule'
                        ]
                ];
            }


            $resultats[] = [

                'id_offre' =>
                    $idOffre,

                'titre' =>
                    $offre['titre'],

                'description' =>
                    $offre['description'],

                'entreprise_nom' =>
                    $offre['entreprise_nom'],

                'entreprise_logo' =>
                    offreLogoUrl(
                        $offre[
                            'entreprise_logo'
                        ]
                    ),

                'secteur' =>
                    $offre['secteur'],

                'lieu' =>
                    $offre['lieu'],

                'type_contrat' =>
                    $offre['type_contrat'],

                'date_publication' =>
                    date(
                        'd/m/Y',
                        strtotime(
                            $offre[
                                'date_publication'
                            ]
                        )
                    ),

                'date_limite' =>
                    date(
                        'd/m/Y',
                        strtotime(
                            $offre[
                                'date_limite'
                            ]
                        )
                    ),

                'pourcentage' =>
                    $pourcentage,

                'label_pertinence' =>
                    labelPertinenceOffre(
                        $pourcentage
                    ),

                'badges' =>
                    badgesOffreCandidat(
                        $offre,
                        $dejaPostule,
                        $dejaSauvegardee
                    ),

                'deja_postule' =>
                    $dejaPostule,

                'deja_sauvegardee' =>
                    $dejaSauvegardee,

                'teletravail' =>
                    (int)
                    $offre[
                        'teletravail'
                    ] === 1,

                'nombre_postes' =>
                    count($postes),

                'postes' =>
                    $resumePostes
            ];
        }


        if (
            $tri === 'pertinence'
        ) {

            usort(
                $resultats,
                static function (
                    array $a,
                    array $b
                ): int {

                    return
                        $b['pourcentage']
                        <=>
                        $a['pourcentage'];
                }
            );
        }


        offreJson(
            [
                'success' => true,
                'resultats' =>
                    $resultats
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | DÉTAIL D'UNE CAMPAGNE
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'get_offer_detail'
    ) {

        $idOffre =
            (int) (
                $_POST['id_offre']
                ?? 0
            );


        if (
            $idOffre <= 0
        ) {

            throw new RuntimeException(
                'Offre invalide.'
            );
        }


        $offre =
            recupererOffre(
                $pdo,
                $idOffre
            );


        if (!$offre) {

            throw new RuntimeException(
                'Cette offre n’existe pas ou plus.'
            );
        }


        $postes =
            recupererPostesOffre(
                $pdo,
                $idOffre,
                $idUtilisateur
            );


        $stmt = $pdo->prepare("
            SELECT
                id_candidature,
                id_poste,
                statut
            FROM candidatures
            WHERE id_offre = ?
              AND id_utilisateur = ?
            ORDER BY date_candidature DESC
        ");

        $stmt->execute([
            $idOffre,
            $idUtilisateur
        ]);

        $candidatures =
            $stmt->fetchAll(
                PDO::FETCH_ASSOC
            );


        $stmt = $pdo->prepare("
            SELECT 1
            FROM offres_sauvegardees
            WHERE id_offre = ?
              AND id_utilisateur = ?
            LIMIT 1
        ");

        $stmt->execute([
            $idOffre,
            $idUtilisateur
        ]);

        $dejaSauvegardee =
            (bool) $stmt->fetchColumn();


        $joursDepuisPublication =
            (
                time()
                - strtotime(
                    $offre[
                        'date_publication'
                    ]
                )
            ) / 86400;


        $heuresAvantLimite =
            (
                strtotime(
                    $offre[
                        'date_limite'
                    ]
                    . ' 23:59:59'
                )
                - time()
            ) / 3600;


        $expiree =
            $heuresAvantLimite <= 0;


        $totalCompetences =
            0;

        $totalCompetencesPossedees =
            0;


        foreach (
            $postes as $poste
        ) {

            $totalCompetences +=
                (int)
                (
                    $poste[
                        'nb_competences_demandees'
                    ]
                    ?? 0
                );

            $totalCompetencesPossedees +=
                (int)
                (
                    $poste[
                        'nb_competences_possedees'
                    ]
                    ?? 0
                );
        }


        offreJson(
            [
                'success' => true,

                'offre' => [

                    'id_offre' =>
                        $idOffre,

                    'titre' =>
                        $offre['titre'],

                    'description' =>
                        $offre['description'],

                    'entreprise_nom' =>
                        $offre[
                            'entreprise_nom'
                        ],

                    'entreprise_logo' =>
                        offreLogoUrl(
                            $offre[
                                'entreprise_logo'
                            ]
                        ),

                    'entreprise_secteur' =>
                        $offre['secteur'],

                    'entreprise_description' =>
                        $offre[
                            'entreprise_description'
                        ],

                    'entreprise_site_web' =>
                        $offre['site_web'],

                    'entreprise_annee' =>
                        $offre[
                            'annee_creation'
                        ],

                    'entreprise_adresse' =>
                        $offre[
                            'entreprise_adresse'
                        ],

                    'lieu' =>
                        $offre['lieu'],

                    'type_contrat' =>
                        $offre[
                            'type_contrat'
                        ],

                    'teletravail' =>
                        (int)
                        $offre[
                            'teletravail'
                        ] === 1,

                    'date_publication' =>
                        date(
                            'd/m/Y',
                            strtotime(
                                $offre[
                                    'date_publication'
                                ]
                            )
                        ),

                    'date_limite' =>
                        date(
                            'd/m/Y',
                            strtotime(
                                $offre[
                                    'date_limite'
                                ]
                            )
                        ),

                    'expire_bientot' =>
                        $heuresAvantLimite > 0
                        && $heuresAvantLimite <= 48,

                    'expiree' =>
                        $expiree,

                    'nouveau' =>
                        $joursDepuisPublication <= 7,


                    'postes' =>
                        $postes,


                    'nombre_postes' =>
                        count($postes),


                    'nb_competences_possedees' =>
                        $totalCompetencesPossedees,

                    'nb_competences_demandees' =>
                        $totalCompetences,


                    'candidatures' =>
                        array_map(
                            static function (
                                array $candidature
                            ): array {

                                return [

                                    'id_candidature' =>
                                        (int)
                                        $candidature[
                                            'id_candidature'
                                        ],

                                    'id_poste' =>
                                        (int)
                                        $candidature[
                                            'id_poste'
                                        ],

                                    'statut' =>
                                        $candidature[
                                            'statut'
                                        ]
                                ];
                            },
                            $candidatures
                        ),

                    'nb_candidatures' =>
                        count($candidatures),

                    'deja_postule' =>
                        !empty(
                            $candidatures
                        ),

                    'deja_sauvegardee' =>
                        $dejaSauvegardee
                ]
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | DOCUMENTS DU CANDIDAT
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'get_documents'
    ) {

        $stmt = $pdo->prepare("
            SELECT
                id_document,
                type_document,
                nom_fichier,
                chemin_fichier,
                taille_fichier,
                extension_fichier,
                est_principal,
                created_at
            FROM documents_utilisateur
            WHERE id_utilisateur = ?
              AND statut = 'actif'
            ORDER BY
                type_document ASC,
                est_principal DESC,
                created_at DESC
        ");

        $stmt->execute([
            $idUtilisateur
        ]);

        $documents =
            $stmt->fetchAll(
                PDO::FETCH_ASSOC
            );


        $resultats = [];


        foreach (
            $documents as $document
        ) {

            $resultats[] = [

                'id_document' =>
                    (int)
                    $document[
                        'id_document'
                    ],

                'type_document' =>
                    $document[
                        'type_document'
                    ],

                'type_label' =>
                    labelTypeDocument(
                        $document[
                            'type_document'
                        ]
                    ),

                'nom_fichier' =>
                    $document[
                        'nom_fichier'
                    ],

                'taille' =>
                    $document[
                        'taille_fichier'
                    ]
                    ? round(
                        $document[
                            'taille_fichier'
                        ] / 1024,
                        1
                    ) . ' Ko'
                    : '',

                'extension' =>
                    strtoupper(
                        (string)
                        $document[
                            'extension_fichier'
                        ]
                    ),

                'est_principal' =>
                    (int)
                    $document[
                        'est_principal'
                    ] === 1,

                'date' =>
                    date(
                        'd/m/Y',
                        strtotime(
                            $document[
                                'created_at'
                            ]
                        )
                    )
            ];
        }


        offreJson(
            [
                'success' => true,
                'documents' =>
                    $resultats
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | SAUVEGARDER UNE OFFRE
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'save_offer'
    ) {

        $idOffre =
            (int) (
                $_POST['id_offre']
                ?? 0
            );


        if (
            $idOffre <= 0
        ) {

            throw new RuntimeException(
                'Offre invalide.'
            );
        }


        $stmt = $pdo->prepare("
            SELECT 1
            FROM offres_emploi
            WHERE id_offre = ?
              AND statut = 'active'
              AND date_limite >= CURDATE()
            LIMIT 1
        ");

        $stmt->execute([
            $idOffre
        ]);


        if (
            !$stmt->fetchColumn()
        ) {

            throw new RuntimeException(
                'Cette offre n’est plus disponible.'
            );
        }


        $stmt = $pdo->prepare("
            SELECT 1
            FROM offres_sauvegardees
            WHERE id_utilisateur = ?
              AND id_offre = ?
            LIMIT 1
        ");

        $stmt->execute([
            $idUtilisateur,
            $idOffre
        ]);


        if (
            $stmt->fetchColumn()
        ) {

            offreJson(
                [
                    'success' => true,
                    'message' =>
                        'Offre déjà sauvegardée.'
                ]
            );
        }


        $stmt = $pdo->prepare("
            INSERT INTO offres_sauvegardees
                (
                    id_utilisateur,
                    id_offre,
                    type_sauvegarde
                )
            VALUES
                (?, ?, 'favori')
        ");

        $stmt->execute([
            $idUtilisateur,
            $idOffre
        ]);


        offreJson(
            [
                'success' => true,
                'message' =>
                    'Offre sauvegardée.'
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | RETIRER DES FAVORIS
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'remove_saved_offer'
    ) {

        $idOffre =
            (int) (
                $_POST['id_offre']
                ?? 0
            );


        if (
            $idOffre <= 0
        ) {

            throw new RuntimeException(
                'Offre invalide.'
            );
        }


        $stmt = $pdo->prepare("
            DELETE FROM offres_sauvegardees
            WHERE id_utilisateur = ?
              AND id_offre = ?
        ");

        $stmt->execute([
            $idUtilisateur,
            $idOffre
        ]);


        offreJson(
            [
                'success' => true,
                'message' =>
                    'Offre retirée des favoris.'
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | CANDIDATURE
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'apply_offer'
    ) {

        $idOffre =
            (int) (
                $_POST['id_offre']
                ?? 0
            );


        $idPoste =
            (int) (
                $_POST['id_poste']
                ?? 0
            );


        $lettre =
            trim(
                (string) (
                    $_POST[
                        'lettre_motivation'
                    ]
                    ?? ''
                )
            );


        $documentsSelectionnes =
            $_POST['documents']
            ?? [];


        if (
            !is_array(
                $documentsSelectionnes
            )
        ) {

            $documentsSelectionnes = [];
        }


        if (
            $idOffre <= 0
        ) {

            throw new RuntimeException(
                'Offre invalide.'
            );
        }


        if (
            $idPoste <= 0
        ) {

            throw new RuntimeException(
                'Veuillez sélectionner un poste.'
            );
        }


        $offre =
            recupererOffre(
                $pdo,
                $idOffre
            );


        if (!$offre) {

            throw new RuntimeException(
                'Cette offre n’existe pas.'
            );
        }


        if (
            $offre['statut']
            !== 'active'
            ||
            strtotime(
                $offre['date_limite']
            )
            < strtotime('today')
        ) {

            throw new RuntimeException(
                'Cette offre n’est plus disponible.'
            );
        }


        $stmt = $pdo->prepare("
            SELECT
                id_poste,
                id_offre,
                titre_poste
            FROM postes_offre
            WHERE id_poste = ?
              AND id_offre = ?
            LIMIT 1
        ");

        $stmt->execute([
            $idPoste,
            $idOffre
        ]);


        $poste =
            $stmt->fetch(
                PDO::FETCH_ASSOC
            );


        if (!$poste) {

            throw new RuntimeException(
                'Le poste sélectionné ne correspond pas à cette offre.'
            );
        }


        $stmt = $pdo->prepare("
            SELECT id_candidature
            FROM candidatures
            WHERE id_poste = ?
              AND id_utilisateur = ?
            LIMIT 1
        ");

        $stmt->execute([
            $idPoste,
            $idUtilisateur
        ]);


        if (
            $stmt->fetchColumn()
        ) {

            throw new RuntimeException(
                'Vous avez déjà postulé à ce poste.'
            );
        }


        $documentsRequis =
            recupererDocumentsPoste(
                $pdo,
                $idPoste
            );


        $documentsSelectionnesNettoyes =
            [];


        foreach (
            $documentsSelectionnes
            as $type => $idDocument
        ) {

            $type =
                trim(
                    (string) $type
                );

            $idDocument =
                (int) $idDocument;


            if (
                $type === ''
                || $idDocument <= 0
            ) {

                continue;
            }


            $documentsSelectionnesNettoyes[
                $type
            ] =
                $idDocument;
        }


        /*
        |--------------------------------------------------------------------------
        | NOUVEAUX FICHIERS UPLOADÉS PENDANT LA CANDIDATURE
        |--------------------------------------------------------------------------
        */

        $nouveauxFichiers =
            ofNormaliserNouveauxFichiers(
                $_FILES['new_documents']
                ?? []
            );


        foreach (
            $nouveauxFichiers as $type => $fichier
        ) {

            if (
                isset(
                    $documentsSelectionnesNettoyes[
                        $type
                    ]
                )
            ) {

                throw new RuntimeException(

                    'Un document existant et un nouveau fichier ont tous les deux '
                    . 'été fournis pour « '
                    . labelTypeDocument($type)
                    . ' ». Merci de n’en choisir qu’un.'
                );
            }
        }


        $typesDemandes = [];


        foreach (
            $documentsRequis as $requis
        ) {

            $type =
                (string)
                $requis[
                    'type_document'
                ];


            $typesDemandes[$type] = [

                'obligatoire' =>
                    (int)
                    $requis[
                        'obligatoire'
                    ] === 1
            ];


            if (
                (int)
                $requis[
                    'obligatoire'
                ] === 1
                &&
                !isset(
                    $documentsSelectionnesNettoyes[
                        $type
                    ]
                )
                &&
                !isset(
                    $nouveauxFichiers[
                        $type
                    ]
                )
            ) {

                throw new RuntimeException(

                    'Le document obligatoire « '
                    . labelTypeDocument($type)
                    . ' » doit être sélectionné ou ajouté.'
                );
            }
        }


        foreach (
            $nouveauxFichiers as $type => $fichier
        ) {

            if (
                !isset(
                    $typesDemandes[$type]
                )
            ) {

                throw new RuntimeException(

                    'Le document « '
                    . labelTypeDocument($type)
                    . ' » n’est pas demandé pour ce poste.'
                );
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Validation pure (pas de déplacement encore) des nouveaux fichiers
        |--------------------------------------------------------------------------
        */

        $nouveauxDocumentsValides = [];


        foreach (
            $nouveauxFichiers as $type => $fichier
        ) {

            $nouveauxDocumentsValides[$type] =
                ofValiderNouveauDocument(
                    $type,
                    $fichier
                );
        }


        $documentsValides = [];


        foreach (
            $documentsSelectionnesNettoyes
            as $type => $idDocument
        ) {


            if (
                !isset(
                    $typesDemandes[$type]
                )
            ) {

                throw new RuntimeException(

                    'Le document « '
                    . labelTypeDocument($type)
                    . ' » n’est pas demandé pour ce poste.'
                );
            }


            $stmt = $pdo->prepare("
                SELECT
                    id_document,
                    type_document,
                    nom_fichier
                FROM documents_utilisateur
                WHERE id_document = ?
                  AND id_utilisateur = ?
                  AND statut = 'actif'
                LIMIT 1
            ");

            $stmt->execute([
                $idDocument,
                $idUtilisateur
            ]);


            $document =
                $stmt->fetch(
                    PDO::FETCH_ASSOC
                );


            if (!$document) {

                throw new RuntimeException(
                    'Un des documents sélectionnés n’est plus disponible.'
                );
            }


            if (
                $document[
                    'type_document'
                ]
                !==
                $type
            ) {

                throw new RuntimeException(

                    'Le document « '
                    . $document['nom_fichier']
                    . ' » ne correspond pas au type demandé.'
                );
            }


            $documentsValides[] = [

                'id_document' =>
                    (int)
                    $document[
                        'id_document'
                    ],

                'type_document' =>
                    $document[
                        'type_document'
                    ]
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | Déplacement physique des nouveaux fichiers
        |--------------------------------------------------------------------------
        |
        | Fait APRÈS toutes les validations, AVANT la transaction SQL.
        | Chaque fichier déplacé est mémorisé pour pouvoir être supprimé
        | proprement si la suite (transaction) échoue.
        |--------------------------------------------------------------------------
        */

        $fichiersDeplaces = [];


        if (
            !empty(
                $nouveauxDocumentsValides
            )
        ) {

            [$uploadRelativeDir, $uploadAbsoluteDir] =
                ofUploadDirectories(
                    $idUtilisateur
                );


            if (!is_dir($uploadAbsoluteDir)) {

                if (
                    !mkdir(
                        $uploadAbsoluteDir,
                        0755,
                        true
                    )
                ) {

                    throw new RuntimeException(
                        'Impossible de créer le dossier de stockage des documents.'
                    );
                }
            }


            try {

                foreach (
                    $nouveauxDocumentsValides
                    as $type => &$info
                ) {

                    $safeName =
                        ofGenererNomFichierSecurise(
                            $idUtilisateur,
                            $info['extension']
                        );

                    $destinationAbsolue =
                        $uploadAbsoluteDir
                        . $safeName;


                    if (
                        !move_uploaded_file(
                            $info['tmp_name'],
                            $destinationAbsolue
                        )
                    ) {

                        throw new RuntimeException(

                            'Impossible d’enregistrer le document « '
                            . labelTypeDocument($type)
                            . ' ».'
                        );
                    }


                    $fichiersDeplaces[] =
                        $destinationAbsolue;

                    $info['chemin_fichier'] =
                        $uploadRelativeDir
                        . $safeName;
                }

                unset($info);

            } catch (
                Throwable $e
            ) {

                foreach (
                    $fichiersDeplaces as $chemin
                ) {

                    if (is_file($chemin)) {
                        @unlink($chemin);
                    }
                }

                throw $e;
            }
        }


        /*
        |----------------------------------------------------------------------
        | Résolution du recruteur destinataire
        |
        | - Priorité   : offres_emploi.id_createur
        | - Fallback   : entreprises.id_utilisateur
        | - Skip si 0
        |----------------------------------------------------------------------
        */

        $idRecruteurDestinataire = getRecruteurPourOffre(
            $pdo,
            $idOffre
        );


        $pdo->beginTransaction();


        try {


            $stmt = $pdo->prepare("
                INSERT INTO candidatures
                    (
                        id_offre,
                        id_poste,
                        id_utilisateur,
                        lettre_motivation,
                        statut,
                        source
                    )
                VALUES
                    (
                        ?,
                        ?,
                        ?,
                        ?,
                        'en_attente',
                        'directe'
                    )
            ");


            $stmt->execute([

                $idOffre,

                $idPoste,

                $idUtilisateur,

                $lettre !== ''
                    ? $lettre
                    : null
            ]);


            $idCandidature =
                (int)
                $pdo->lastInsertId();


            if (
                !empty(
                    $documentsValides
                )
            ) {

                $stmtDocument =
                    $pdo->prepare("
                        INSERT INTO candidature_documents
                            (
                                id_candidature,
                                id_document,
                                type_document
                            )
                        VALUES
                            (?, ?, ?)
                    ");


                foreach (
                    $documentsValides
                    as $document
                ) {

                    $stmtDocument->execute([

                        $idCandidature,

                        $document[
                            'id_document'
                        ],

                        $document[
                            'type_document'
                        ]
                    ]);
                }
            }


            if (
                !empty(
                    $nouveauxDocumentsValides
                )
            ) {

                $stmtInsertDocument =
                    $pdo->prepare("
                        INSERT INTO documents_utilisateur
                            (
                                id_utilisateur,
                                type_document,
                                nom_fichier,
                                chemin_fichier,
                                taille_fichier,
                                extension_fichier,
                                est_principal,
                                statut
                            )
                        VALUES
                            (?, ?, ?, ?, ?, ?, 0, 'actif')
                    ");


                $stmtDocumentCandidature =
                    $pdo->prepare("
                        INSERT INTO candidature_documents
                            (
                                id_candidature,
                                id_document,
                                type_document
                            )
                        VALUES
                            (?, ?, ?)
                    ");


                foreach (
                    $nouveauxDocumentsValides
                    as $type => $info
                ) {

                    $stmtInsertDocument->execute([

                        $idUtilisateur,

                        $type,

                        $info['nom_fichier'],

                        $info['chemin_fichier'],

                        $info['taille'],

                        $info['extension']
                    ]);


                    $idNouveauDocument =
                        (int)
                        $pdo->lastInsertId();


                    $stmtDocumentCandidature->execute([

                        $idCandidature,

                        $idNouveauDocument,

                        $type
                    ]);
                }
            }


            /*
            |--------------------------------------------------------------
            | ➕ AJOUT — Notification au recruteur
            |
            | - Destinataire : $idRecruteurDestinataire (résolu plus haut)
            | - Émetteur     : $idUtilisateur (candidat)
            | - Type         : candidature
            | - Référence    : candidature / id_candidature
            | - Priorité     : normale
            |--------------------------------------------------------------
            */

            if ($idRecruteurDestinataire > 0) {

                $nomCandidat = nomUtilisateur($pdo, $idUtilisateur);

                $titrePoste  = (string) ($poste['titre_poste'] ?? 'ce poste');

                createNotification(
                    $pdo,
                    $idRecruteurDestinataire,
                    $idUtilisateur,
                    'Nouvelle candidature',
                    $nomCandidat
                        . ' a postulé au poste "'
                        . $titrePoste
                        . '".',
                    'candidature',
                    'candidature',
                    $idCandidature,
                    'normale'
                );
            }


            $pdo->commit();


        } catch (
            Throwable $e
        ) {

            if (
                $pdo->inTransaction()
            ) {

                $pdo->rollBack();
            }


            foreach (
                $fichiersDeplaces as $chemin
            ) {

                if (is_file($chemin)) {
                    @unlink($chemin);
                }
            }


            throw $e;
        }


        offreJson(
            [
                'success' => true,

                'message' =>
                    'Votre candidature a été envoyée avec succès.',

                'id_candidature' =>
                    $idCandidature,

                'id_offre' =>
                    $idOffre,

                'id_poste' =>
                    $idPoste
            ]
        );
    }


    /*
    |--------------------------------------------------------------------------
    | SIGNALEMENT
    |--------------------------------------------------------------------------
    */

    if (
        $action === 'report_offer'
    ) {

        $idOffre =
            (int) (
                $_POST['id_offre']
                ?? 0
            );


        $motif =
            trim(
                (string) (
                    $_POST['motif']
                    ?? ''
                )
            );


        if (
            $idOffre <= 0
        ) {

            throw new RuntimeException(
                'Offre invalide.'
            );
        }


        if (
            $motif === ''
        ) {

            throw new RuntimeException(
                'Merci de préciser un motif.'
            );
        }


        error_log(

            'Signalement offre #'
            . $idOffre
            . ' par utilisateur #'
            . $idUtilisateur
            . ' : '
            . $motif
        );


        offreJson(
            [
                'success' => true,

                'message' =>
                    'Signalement enregistré. Merci pour votre vigilance.'
            ]
        );
    }


    throw new RuntimeException(
        'Action inconnue.'
    );


} catch (
    Throwable $e
) {

    error_log(

        'Erreur module offres candidat : '
        . $e->getMessage()
    );


    offreJson(
        [
            'success' => false,
            'message' =>
                $e->getMessage()
        ],
        400
    );
}