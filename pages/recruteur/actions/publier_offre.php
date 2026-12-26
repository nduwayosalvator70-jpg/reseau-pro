<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

try {

    /*
    |--------------------------------------------------------------------------
    | Authentification
    |--------------------------------------------------------------------------
    */

    $user = checkAuth(['recruteur']);

    $pdo = Database::connect();

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    function jsonResponse(
        bool $success,
        string $message = '',
        array $errors = [],
        array $data = [],
        int $status = 200
    ): never {

        http_response_code($status);

        echo json_encode(
            [
                'success' => $success,
                'message' => $message,
                'errors'  => $errors,
                'data'    => $data
            ],
            JSON_UNESCAPED_UNICODE |
            JSON_UNESCAPED_SLASHES
        );

        exit;
    }


    function getUserIdFromAuth(array $user): int
    {
        return (int)(
            $user['id_utilisateur']
            ?? $user['id']
            ?? 0
        );
    }


    function cleanString(mixed $value): string
    {
        return trim((string)$value);
    }


    /*
    |--------------------------------------------------------------------------
    | Méthode HTTP
    |--------------------------------------------------------------------------
    */

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

        jsonResponse(
            false,
            'Méthode HTTP non autorisée.',
            [],
            [],
            405
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Utilisateur
    |--------------------------------------------------------------------------
    */

    $userId = getUserIdFromAuth($user);

    if ($userId <= 0) {

        jsonResponse(
            false,
            'Utilisateur non authentifié.',
            [],
            [],
            401
        );
    }


    /*
    |--------------------------------------------------------------------------
    | CSRF
    |--------------------------------------------------------------------------
    */

    $postedCsrf = cleanString(
        $_POST['csrf_token'] ?? ''
    );

    if (
        $postedCsrf === '' ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals(
            (string)$_SESSION['csrf_token'],
            $postedCsrf
        )
    ) {

        jsonResponse(
            false,
            'Votre session de sécurité a expiré. Actualisez la page puis réessayez.',
            [
                'csrf' => 'Jeton de sécurité invalide.'
            ],
            [],
            419
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Récupération campagne
    |--------------------------------------------------------------------------
    */

    $titre = cleanString(
        $_POST['titre'] ?? ''
    );

    $description = cleanString(
        $_POST['description'] ?? ''
    );

    $lieu = cleanString(
        $_POST['lieu'] ?? ''
    );

    $typeContrat = cleanString(
        $_POST['type_contrat'] ?? ''
    );

    $dateLimite = cleanString(
        $_POST['date_limite'] ?? ''
    );

    $teletravail = isset($_POST['teletravail'])
        ? 1
        : 0;


    /*
    |--------------------------------------------------------------------------
    | Validation générale
    |--------------------------------------------------------------------------
    */

    $errors = [];

    if ($titre === '') {

        $errors['titre'] =
            "Le titre de la campagne est obligatoire.";

    } elseif (mb_strlen($titre) < 3) {

        $errors['titre'] =
            "Le titre doit contenir au moins 3 caractères.";

    } elseif (mb_strlen($titre) > 150) {

        $errors['titre'] =
            "Le titre ne peut pas dépasser 150 caractères.";
    }


    if ($description === '') {

        $errors['description'] =
            "La description générale est obligatoire.";

    } elseif (mb_strlen($description) > 5000) {

        $errors['description'] =
            "La description ne peut pas dépasser 5000 caractères.";
    }


    if ($lieu === '') {

        $errors['lieu'] =
            "Le lieu est obligatoire.";

    } elseif (mb_strlen($lieu) > 150) {

        $errors['lieu'] =
            "Le lieu ne peut pas dépasser 150 caractères.";
    }


    $allowedContracts = [
        'cdi',
        'cdd',
        'stage',
        'freelance',
        'temps_partiel'
    ];

    if (!in_array($typeContrat, $allowedContracts, true)) {

        $errors['type_contrat'] =
            "Le type de contrat sélectionné est invalide.";
    }


    /*
    |--------------------------------------------------------------------------
    | Date limite
    |--------------------------------------------------------------------------
    */

    if ($dateLimite === '') {

        $errors['date_limite'] =
            "La date limite est obligatoire.";

    } else {

        $date = DateTime::createFromFormat(
            'Y-m-d',
            $dateLimite
        );

        $validDate =
            $date !== false &&
            $date->format('Y-m-d') === $dateLimite;

        if (!$validDate) {

            $errors['date_limite'] =
                "La date limite est invalide.";

        } else {

            $today = new DateTime('today');

            if ($date <= $today) {

                $errors['date_limite'] =
                    "La date limite doit être supérieure à aujourd'hui.";
            }
        }
    }


    /*
    |--------------------------------------------------------------------------
    | Postes
    |--------------------------------------------------------------------------
    */

    $postes = $_POST['postes'] ?? [];

    if (!is_array($postes)) {
        $postes = [];
    }

    if (count($postes) === 0) {

        $errors['postes'] =
            "Ajoutez au moins un poste à cette campagne.";
    }


    /*
    |--------------------------------------------------------------------------
    | Validation des postes
    |--------------------------------------------------------------------------
    */

    $allowedExperiences = [
        'debutant',
        'junior',
        'intermediaire',
        'senior',
        'expert'
    ];

    $allowedDocumentTypes = [
        'cv',
        'diplome',
        'certificat_travail',
        'attestation_stage',
        'lettre_recommandation',
        'carte_identite',
        'autre'
    ];

    $validatedPosts = [];

    foreach ($postes as $index => $poste) {

        if (!is_array($poste)) {
            continue;
        }

        $position = (int)$index + 1;

        $titrePoste = cleanString(
            $poste['titre_poste'] ?? ''
        );

        $nombreCandidats = filter_var(
            $poste['nombre_de_candidats_voulus'] ?? null,
            FILTER_VALIDATE_INT
        );

        $descriptionPoste = cleanString(
            $poste['description'] ?? ''
        );

        $profilRecherche = cleanString(
            $poste['profil_recherche'] ?? ''
        );

        $niveauExperience = cleanString(
            $poste['niveau_experience'] ?? ''
        );


        /*
        |--------------------------------------------------------------------------
        | Titre
        |--------------------------------------------------------------------------
        */

        if ($titrePoste === '') {

            $errors["postes.$index.titre_poste"] =
                "Le titre du poste n°{$position} est obligatoire.";

        } elseif (mb_strlen($titrePoste) < 2) {

            $errors["postes.$index.titre_poste"] =
                "Le titre du poste n°{$position} est trop court.";

        } elseif (mb_strlen($titrePoste) > 150) {

            $errors["postes.$index.titre_poste"] =
                "Le titre du poste n°{$position} ne peut pas dépasser 150 caractères.";
        }


        /*
        |--------------------------------------------------------------------------
        | Nombre candidats
        |--------------------------------------------------------------------------
        */

        if (
            $nombreCandidats === false ||
            $nombreCandidats === null ||
            $nombreCandidats < 1
        ) {

            $errors["postes.$index.nombre_de_candidats_voulus"] =
                "Le nombre de candidats souhaité pour le poste n°{$position} doit être au moins égal à 1.";

        } elseif ($nombreCandidats > 100000) {

            $errors["postes.$index.nombre_de_candidats_voulus"] =
                "Le nombre de candidats souhaité pour le poste n°{$position} est trop élevé.";
        }


        /*
        |--------------------------------------------------------------------------
        | Description
        |--------------------------------------------------------------------------
        */

        if (mb_strlen($descriptionPoste) > 5000) {

            $errors["postes.$index.description"] =
                "La description du poste n°{$position} ne peut pas dépasser 5000 caractères.";
        }


        /*
        |--------------------------------------------------------------------------
        | Profil
        |--------------------------------------------------------------------------
        */

        if (mb_strlen($profilRecherche) > 5000) {

            $errors["postes.$index.profil_recherche"] =
                "Le profil recherché du poste n°{$position} ne peut pas dépasser 5000 caractères.";
        }


        /*
        |--------------------------------------------------------------------------
        | Expérience
        |--------------------------------------------------------------------------
        */

        if (
            !in_array(
                $niveauExperience,
                $allowedExperiences,
                true
            )
        ) {

            $errors["postes.$index.niveau_experience"] =
                "Le niveau d'expérience du poste n°{$position} est invalide.";
        }


        /*
        |--------------------------------------------------------------------------
        | Compétences existantes
        |--------------------------------------------------------------------------
        */

        $competences = $poste['competences'] ?? [];

        if (!is_array($competences)) {
            $competences = [];
        }

        $competencesIds = [];

        foreach ($competences as $competenceId) {

            $competenceId = filter_var(
                $competenceId,
                FILTER_VALIDATE_INT
            );

            if (
                $competenceId !== false &&
                $competenceId > 0
            ) {

                $competencesIds[] =
                    (int)$competenceId;
            }
        }

        $competencesIds = array_values(
            array_unique($competencesIds)
        );


        /*
        |--------------------------------------------------------------------------
        | Compétences personnalisées
        |--------------------------------------------------------------------------
        */

        $customCompetences =
            $poste['custom_competences'] ?? [];

        if (!is_array($customCompetences)) {
            $customCompetences = [];
        }

        $cleanCustomCompetences = [];

        foreach ($customCompetences as $custom) {

            $custom = cleanString($custom);

            if ($custom === '') {
                continue;
            }

            if (mb_strlen($custom) > 100) {

                $errors["postes.$index.custom_competences"] =
                    "Une compétence personnalisée du poste n°{$position} dépasse 100 caractères.";

                continue;
            }

            $normalized = mb_strtolower(
                preg_replace(
                    '/\s+/',
                    ' ',
                    $custom
                ),
                'UTF-8'
            );

            if (!isset($cleanCustomCompetences[$normalized])) {

                $cleanCustomCompetences[$normalized] =
                    $custom;
            }
        }

        $cleanCustomCompetences =
            array_values($cleanCustomCompetences);


        /*
        |--------------------------------------------------------------------------
        | Compétences obligatoires
        |--------------------------------------------------------------------------
        */

        if (
            count($competencesIds) === 0 &&
            count($cleanCustomCompetences) === 0
        ) {

            $errors["postes.$index.competences"] =
                "Ajoutez au moins une compétence pour le poste n°{$position}.";
        }


        /*
        |--------------------------------------------------------------------------
        | Documents requis
        |--------------------------------------------------------------------------
        */

        $documents =
            $poste['documents'] ?? [];

        if (!is_array($documents)) {
            $documents = [];
        }

        $validatedDocuments = [];

        $documentTypesSeen = [];

        foreach ($documents as $documentIndex => $document) {

            if (!is_array($document)) {
                continue;
            }

            $typeDocument = cleanString(
                $document['type_document'] ?? ''
            );

            if (
                !in_array(
                    $typeDocument,
                    $allowedDocumentTypes,
                    true
                )
            ) {

                $errors[
                    "postes.$index.documents.$documentIndex"
                ] =
                    "Un document requis du poste n°{$position} est invalide.";

                continue;
            }


            /*
            | Un même type de document ne doit apparaître
            | qu'une seule fois pour un même poste.
            */

            if (isset($documentTypesSeen[$typeDocument])) {
                continue;
            }

            $documentTypesSeen[$typeDocument] = true;

            $obligatoire =
                isset($document['obligatoire']) &&
                (
                    $document['obligatoire'] === '1' ||
                    $document['obligatoire'] === 1 ||
                    $document['obligatoire'] === true
                );

            $validatedDocuments[] = [
                'type_document' => $typeDocument,
                'obligatoire'    => $obligatoire ? 1 : 0
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | Stockage poste validé
        |--------------------------------------------------------------------------
        */

        $validatedPosts[] = [
            'titre_poste' =>
                $titrePoste,

            'nombre_de_candidats_voulus' =>
                (int)$nombreCandidats,

            'description' =>
                $descriptionPoste !== ''
                    ? $descriptionPoste
                    : null,

            'profil_recherche' =>
                $profilRecherche !== ''
                    ? $profilRecherche
                    : null,

            'niveau_experience' =>
                $niveauExperience,

            'competences' =>
                $competencesIds,

            'custom_competences' =>
                $cleanCustomCompetences,

            'documents' =>
                $validatedDocuments
        ];
    }


    /*
    |--------------------------------------------------------------------------
    | S'il existe des erreurs, arrêt
    |--------------------------------------------------------------------------
    */

    if (!empty($errors)) {

        jsonResponse(
            false,
            'Veuillez corriger les informations indiquées.',
            $errors,
            [],
            422
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Transaction
    |--------------------------------------------------------------------------
    */

    try {

        $pdo->beginTransaction();


        /*
        |--------------------------------------------------------------------------
        | Vérification entreprise
        |--------------------------------------------------------------------------
        */

        $stmtEntreprise = $pdo->prepare("
            SELECT
                id_entreprise
            FROM entreprises
            WHERE id_entreprise = (
                SELECT id_entreprise
                FROM entreprises
                WHERE id_utilisateur = ?
                LIMIT 1
            )
            AND id_utilisateur = ?
            LIMIT 1
            FOR UPDATE
        ");

        $stmtEntreprise->execute([
            $userId,
            $userId
        ]);

        $companyId = $stmtEntreprise->fetchColumn();

        if (!$companyId) {

            throw new RuntimeException(
                "Aucune entreprise valide n'est associée à votre compte."
            );
        }

        $companyId = (int)$companyId;


        /*
        |--------------------------------------------------------------------------
        | Validation des compétences sélectionnées
        |--------------------------------------------------------------------------
        */

        $allCompetenceIds = [];

        foreach ($validatedPosts as $validatedPost) {

            foreach (
                $validatedPost['competences']
                as $competenceId
            ) {

                $allCompetenceIds[] =
                    (int)$competenceId;
            }
        }

        $allCompetenceIds = array_values(
            array_unique($allCompetenceIds)
        );


        $validCompetenceIds = [];

        if (!empty($allCompetenceIds)) {

            $placeholders = implode(
                ',',
                array_fill(
                    0,
                    count($allCompetenceIds),
                    '?'
                )
            );

            $stmtCompetences = $pdo->prepare("
                SELECT id_competence
                FROM competences
                WHERE id_competence IN ($placeholders)
            ");

            $stmtCompetences->execute(
                $allCompetenceIds
            );

            $validCompetenceIds = array_map(
                'intval',
                $stmtCompetences->fetchAll(
                    PDO::FETCH_COLUMN
                )
            );

            $invalidCompetences = array_diff(
                $allCompetenceIds,
                $validCompetenceIds
            );

            if (!empty($invalidCompetences)) {

                throw new RuntimeException(
                    "Une ou plusieurs compétences sélectionnées sont invalides."
                );
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Création de l'offre / campagne
        |--------------------------------------------------------------------------
        */

        $stmtOffer = $pdo->prepare("
            INSERT INTO offres_emploi (
                id_entreprise,
                id_createur,
                titre,
                description,
                lieu,
                type_contrat,
                date_limite,
                statut,
                teletravail
            )
            VALUES (
                ?, ?, ?, ?, ?, ?, ?, 'active', ?
            )
        ");

        $stmtOffer->execute([
            $companyId,
            $userId,
            $titre,
            $description,
            $lieu,
            $typeContrat,
            $dateLimite,
            $teletravail
        ]);

        $idOffre = (int)$pdo->lastInsertId();


        if ($idOffre <= 0) {

            throw new RuntimeException(
                "Impossible de créer la campagne de recrutement."
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Préparation insertion poste
        |--------------------------------------------------------------------------
        */

        $stmtPoste = $pdo->prepare("
            INSERT INTO postes_offre (
                id_offre,
                titre_poste,
                nombre_de_candidats_voulus,
                description,
                profil_recherche,
                niveau_experience
            )
            VALUES (
                ?, ?, ?, ?, ?, ?
            )
        ");


        /*
        |--------------------------------------------------------------------------
        | Préparation compétence
        |--------------------------------------------------------------------------
        */

        $stmtLinkCompetence = $pdo->prepare("
            INSERT IGNORE INTO offre_competences (
                id_poste,
                id_competence
            )
            VALUES (?, ?)
        ");


        /*
        |--------------------------------------------------------------------------
        | Recherche compétence personnalisée
        |--------------------------------------------------------------------------
        */

        $stmtFindCompetence = $pdo->prepare("
            SELECT id_competence
            FROM competences
            WHERE LOWER(TRIM(nom_competence))
                = LOWER(TRIM(?))
            LIMIT 1
        ");


        /*
        |--------------------------------------------------------------------------
        | Création compétence personnalisée
        |--------------------------------------------------------------------------
        */

        $stmtInsertCompetence = $pdo->prepare("
            INSERT INTO competences (
                nom_competence,
                is_custom
            )
            VALUES (?, 1)
        ");


        /*
        |--------------------------------------------------------------------------
        | Documents requis
        |--------------------------------------------------------------------------
        */

        $stmtDocument = $pdo->prepare("
            INSERT INTO offre_documents_requis (
                id_poste,
                type_document,
                obligatoire,
                ordre
            )
            VALUES (?, ?, ?, ?)
        ");


        /*
        |--------------------------------------------------------------------------
        | Création de tous les postes
        |--------------------------------------------------------------------------
        */

        $createdPosts = 0;

        foreach ($validatedPosts as $validatedPost) {

            /*
            |--------------------------------------------------------------
            | Poste
            |--------------------------------------------------------------
            */

            $stmtPoste->execute([
                $idOffre,
                $validatedPost['titre_poste'],
                $validatedPost['nombre_de_candidats_voulus'],
                $validatedPost['description'],
                $validatedPost['profil_recherche'],
                $validatedPost['niveau_experience']
            ]);

            $idPoste = (int)$pdo->lastInsertId();

            if ($idPoste <= 0) {

                throw new RuntimeException(
                    "Impossible de créer l'un des postes."
                );
            }

            $createdPosts++;


            /*
            |--------------------------------------------------------------
            | Compétences existantes
            |--------------------------------------------------------------
            */

            foreach (
                $validatedPost['competences']
                as $competenceId
            ) {

                if (
                    !in_array(
                        (int)$competenceId,
                        $validCompetenceIds,
                        true
                    )
                ) {

                    throw new RuntimeException(
                        "Une compétence sélectionnée n'existe plus."
                    );
                }

                $stmtLinkCompetence->execute([
                    $idPoste,
                    (int)$competenceId
                ]);
            }


            /*
            |--------------------------------------------------------------
            | Compétences personnalisées
            |--------------------------------------------------------------
            */

            foreach (
                $validatedPost['custom_competences']
                as $customName
            ) {

                $stmtFindCompetence->execute([
                    $customName
                ]);

                $existingId =
                    $stmtFindCompetence->fetchColumn();

                if ($existingId !== false) {

                    $competenceId =
                        (int)$existingId;

                } else {

                    $stmtInsertCompetence->execute([
                        $customName
                    ]);

                    $competenceId =
                        (int)$pdo->lastInsertId();
                }

                if ($competenceId <= 0) {

                    throw new RuntimeException(
                        "Impossible de créer une compétence personnalisée."
                    );
                }

                $stmtLinkCompetence->execute([
                    $idPoste,
                    $competenceId
                ]);
            }


            /*
            |--------------------------------------------------------------
            | Documents
            |--------------------------------------------------------------
            */

            $ordre = 1;

            foreach (
                $validatedPost['documents']
                as $document
            ) {

                $stmtDocument->execute([
                    $idPoste,
                    $document['type_document'],
                    $document['obligatoire'],
                    $ordre
                ]);

                $ordre++;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Contrôle final
        |--------------------------------------------------------------------------
        */

        if ($createdPosts === 0) {

            throw new RuntimeException(
                "Aucun poste n'a pu être créé."
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Commit
        |--------------------------------------------------------------------------
        */

        $pdo->commit();


        /*
        |--------------------------------------------------------------------------
        | Nouveau CSRF
        |--------------------------------------------------------------------------
        */

        $_SESSION['csrf_token'] =
            bin2hex(random_bytes(32));


        /*
        |--------------------------------------------------------------------------
        | Réponse
        |--------------------------------------------------------------------------
        */

        jsonResponse(
            true,
            'Votre campagne de recrutement a été publiée avec succès.',
            [],
            [
                'id_offre' =>
                    $idOffre,

                'nombre_postes' =>
                    $createdPosts
            ]
        );


    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log(
            'Erreur publication campagne : ' .
            $exception->getMessage()
        );

        jsonResponse(
            false,
            'Une erreur est survenue lors de la publication. Veuillez réessayer.',
            [],
            [],
            500
        );
    }


} catch (Throwable $exception) {

    error_log(
        'Erreur action publier_offre : ' .
        $exception->getMessage()
    );

    http_response_code(500);

    echo json_encode(
        [
            'success' => false,
            'message' =>
                'Une erreur interne est survenue.'
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}