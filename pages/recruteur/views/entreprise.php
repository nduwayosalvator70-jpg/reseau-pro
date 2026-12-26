<?php

declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['recruteur']);
$pdo  = Database::connect();

$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';

$idUtilisateur = (int) (
    $user['id_utilisateur']
    ?? $user['id']
    ?? 0
);

if ($idUtilisateur <= 0) {
    echo '
        <div class="entreprise-error">
            <i class="fa-solid fa-circle-exclamation"></i>
            <h2>Utilisateur introuvable</h2>
            <p>Impossible de récupérer votre compte.</p>
        </div>
    ';
    return;
}

/*
|--------------------------------------------------------------------------
| RÉCUPÉRER L'ENTREPRISE DU RECRUTEUR CONNECTÉ
|--------------------------------------------------------------------------
*/

$stmt = $pdo->prepare("
    SELECT
        id_entreprise,
        id_utilisateur,
        nom,
        secteur,
        adresse,
        telephone,
        email,
        logo,
        description,
        site_web,
        annee_creation,
        created_at,
        updated_at
    FROM entreprises
    WHERE id_utilisateur = ?
    LIMIT 1
");

$stmt->execute([$idUtilisateur]);

$entreprise = $stmt->fetch(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| URL DU LOGO
|--------------------------------------------------------------------------
*/

$logoUrl = '';

if (!empty($entreprise['logo'])) {

    $logo = basename((string) $entreprise['logo']);

    $logoUrl = $baseUrl . 'uploads/entreprises/' . $logo;
}

/*
|--------------------------------------------------------------------------
| INITIALLES
|--------------------------------------------------------------------------
*/

$initiales = 'EN';

if ($entreprise && !empty($entreprise['nom'])) {

    $nomEntreprise = trim($entreprise['nom']);

    $mots = preg_split('/\s+/', $nomEntreprise);

    if (count($mots) >= 2) {

        $initiales =
            mb_strtoupper(
                mb_substr($mots[0], 0, 1)
                . mb_substr($mots[1], 0, 1)
            );

    } else {

        $initiales =
            mb_strtoupper(
                mb_substr($nomEntreprise, 0, 2)
            );
    }
}

?>

<div
    class="entreprise-page"
    id="entrepriseRecruteurPage"
    data-action-url="<?= htmlspecialchars(
        $baseUrl . 'pages/recruteur/actions/entreprise.php',
        ENT_QUOTES,
        'UTF-8'
    ) ?>"
>

    <?php if (!$entreprise): ?>

        <!-- =====================================================
             AUCUNE ENTREPRISE
        ====================================================== -->

        <section class="entreprise-empty">

            <div class="entreprise-empty-icon">
                <i class="fa-solid fa-building"></i>
            </div>

            <h1>
                Mon entreprise
            </h1>

            <p>
                Aucune entreprise n'est actuellement associée
                à votre compte recruteur.
            </p>

            <div class="entreprise-empty-info">
                <i class="fa-solid fa-circle-info"></i>

                <span>
                    Votre entreprise doit être associée à votre
                    compte avant de pouvoir être gérée ici.
                </span>
            </div>

        </section>

    <?php else: ?>

        <!-- =====================================================
             HEADER
        ====================================================== -->

        <section class="entreprise-header-card">

            <div class="entreprise-header-left">

                <div class="entreprise-logo-wrapper">

                    <?php if ($logoUrl !== ''): ?>

                        <img
                            src="<?= htmlspecialchars(
                                $logoUrl,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            alt="Logo de <?= htmlspecialchars(
                                $entreprise['nom'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>"
                            id="entrepriseLogoPreview"
                            class="entreprise-logo"
                        >

                    <?php else: ?>

                        <div
                            class="entreprise-logo-placeholder"
                            id="entrepriseLogoPreview"
                        >
                            <?= htmlspecialchars(
                                $initiales,
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </div>

                    <?php endif; ?>

                    <button
                        type="button"
                        class="entreprise-logo-button"
                        id="changeEntrepriseLogo"
                        title="Modifier le logo"
                    >
                        <i class="fa-solid fa-camera"></i>
                    </button>

                    <input
                        type="file"
                        id="entrepriseLogoInput"
                        accept="image/jpeg,image/png,image/webp"
                        hidden
                    >

                </div>

                <div class="entreprise-header-info">

                    <span class="entreprise-eyebrow">
                        MON ENTREPRISE
                    </span>

                    <h1 id="entrepriseHeaderName">
                        <?= htmlspecialchars(
                            $entreprise['nom'],
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </h1>

                    <p id="entrepriseHeaderSector">

                        <i class="fa-solid fa-briefcase"></i>

                        <?= htmlspecialchars(
                            $entreprise['secteur']
                            ?: 'Secteur non renseigné',
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>

                    </p>

                </div>

            </div>

            <button
                type="button"
                class="btn-edit-entreprise"
                id="openEntrepriseEdit"
            >
                <i class="fa-solid fa-pen"></i>
                Modifier
            </button>

        </section>


        <!-- =====================================================
             CONTENU
        ====================================================== -->

        <div class="entreprise-content-grid">

            <!-- =================================================
                 PRÉSENTATION
            ================================================== -->

            <section class="entreprise-card entreprise-description-card">

                <div class="entreprise-card-header">

                    <div>

                        <span class="entreprise-card-eyebrow">
                            PRÉSENTATION
                        </span>

                        <h2>
                            À propos de l'entreprise
                        </h2>

                    </div>

                    <i class="fa-solid fa-align-left"></i>

                </div>

                <div
                    class="entreprise-description"
                    id="entrepriseDescription"
                >

                    <?php if (!empty($entreprise['description'])): ?>

                        <?= nl2br(
                            htmlspecialchars(
                                $entreprise['description'],
                                ENT_QUOTES,
                                'UTF-8'
                            )
                        ) ?>

                    <?php else: ?>

                        <span class="entreprise-empty-value">
                            Aucune description renseignée.
                        </span>

                    <?php endif; ?>

                </div>

            </section>


            <!-- =================================================
                 INFORMATIONS
            ================================================== -->

            <section class="entreprise-card">

                <div class="entreprise-card-header">

                    <div>

                        <span class="entreprise-card-eyebrow">
                            INFORMATIONS
                        </span>

                        <h2>
                            Informations générales
                        </h2>

                    </div>

                    <i class="fa-solid fa-building"></i>

                </div>

                <div class="entreprise-info-list">

                    <div class="entreprise-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-location-dot"></i>
                        </div>

                        <div>
                            <span>Adresse</span>

                            <strong id="entrepriseAdresse">

                                <?= htmlspecialchars(
                                    $entreprise['adresse']
                                    ?: 'Non renseignée',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </strong>
                        </div>

                    </div>


                    <div class="entreprise-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-phone"></i>
                        </div>

                        <div>
                            <span>Téléphone</span>

                            <strong id="entrepriseTelephone">

                                <?= htmlspecialchars(
                                    $entreprise['telephone']
                                    ?: 'Non renseigné',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </strong>
                        </div>

                    </div>


                    <div class="entreprise-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-envelope"></i>
                        </div>

                        <div>
                            <span>Email</span>

                            <strong id="entrepriseEmail">

                                <?= htmlspecialchars(
                                    $entreprise['email']
                                    ?: 'Non renseigné',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </strong>
                        </div>

                    </div>


                    <div class="entreprise-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-globe"></i>
                        </div>

                        <div>
                            <span>Site web</span>

                            <?php if (!empty($entreprise['site_web'])): ?>

                                <a
                                    href="<?= htmlspecialchars(
                                        $entreprise['site_web'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>"
                                    target="_blank"
                                    rel="noopener"
                                    id="entrepriseSite"
                                >
                                    <?= htmlspecialchars(
                                        $entreprise['site_web'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </a>

                            <?php else: ?>

                                <strong id="entrepriseSite">
                                    Non renseigné
                                </strong>

                            <?php endif; ?>

                        </div>

                    </div>


                    <div class="entreprise-info-item">

                        <div class="info-icon">
                            <i class="fa-solid fa-calendar"></i>
                        </div>

                        <div>
                            <span>Année de création</span>

                            <strong id="entrepriseAnnee">

                                <?= htmlspecialchars(
                                    $entreprise['annee_creation']
                                    ?: 'Non renseignée',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>

                            </strong>

                        </div>

                    </div>

                </div>

            </section>

        </div>


        <!-- =====================================================
             MODAL MODIFICATION
        ====================================================== -->

        <div
            class="entreprise-modal"
            id="entrepriseEditModal"
            aria-hidden="true"
        >

            <div
                class="entreprise-modal-backdrop"
                id="closeEntrepriseModalBackdrop"
            ></div>

            <div
                class="entreprise-modal-box"
                role="dialog"
                aria-modal="true"
                aria-labelledby="entrepriseModalTitle"
            >

                <div class="entreprise-modal-header">

                    <div>

                        <span>
                            GESTION DE L'ENTREPRISE
                        </span>

                        <h2 id="entrepriseModalTitle">
                            Modifier mon entreprise
                        </h2>

                    </div>

                    <button
                        type="button"
                        class="entreprise-modal-close"
                        id="closeEntrepriseModal"
                        aria-label="Fermer"
                    >
                        <i class="fa-solid fa-xmark"></i>
                    </button>

                </div>


                <form
                    id="entrepriseEditForm"
                    class="entreprise-form"
                >

                    <div
                        class="entreprise-form-alert"
                        id="entrepriseFormAlert"
                        hidden
                    ></div>


                    <div class="form-grid">

                        <div class="form-group form-full">

                            <label for="entrepriseNom">
                                Nom de l'entreprise
                            </label>

                            <input
                                type="text"
                                id="entrepriseNom"
                                name="nom"
                                maxlength="150"
                                required
                                value="<?= htmlspecialchars(
                                    $entreprise['nom'],
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                        </div>


                        <div class="form-group">

                            <label for="entrepriseSecteur">
                                Secteur d'activité
                            </label>

                            <input
                                type="text"
                                id="entrepriseSecteur"
                                name="secteur"
                                maxlength="100"
                                value="<?= htmlspecialchars(
                                    $entreprise['secteur'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                        </div>


                        <div class="form-group">

                            <label for="entrepriseAnneeInput">
                                Année de création
                            </label>

                            <input
                                type="number"
                                id="entrepriseAnneeInput"
                                name="annee_creation"
                                min="1800"
                                max="<?= date('Y') ?>"
                                value="<?= htmlspecialchars(
                                    (string) (
                                        $entreprise['annee_creation']
                                        ?? ''
                                    ),
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                        </div>


                        <div class="form-group form-full">

                            <label for="entrepriseAdresseInput">
                                Adresse
                            </label>

                            <input
                                type="text"
                                id="entrepriseAdresseInput"
                                name="adresse"
                                maxlength="255"
                                value="<?= htmlspecialchars(
                                    $entreprise['adresse'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                        </div>


                        <div class="form-group">

                            <label for="entrepriseTelephoneInput">
                                Téléphone
                            </label>

                            <input
                                type="text"
                                id="entrepriseTelephoneInput"
                                name="telephone"
                                maxlength="30"
                                value="<?= htmlspecialchars(
                                    $entreprise['telephone'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                        </div>


                        <div class="form-group">

                            <label for="entrepriseEmailInput">
                                Email
                            </label>

                            <input
                                type="email"
                                id="entrepriseEmailInput"
                                name="email"
                                maxlength="150"
                                value="<?= htmlspecialchars(
                                    $entreprise['email'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                        </div>


                        <div class="form-group form-full">

                            <label for="entrepriseSiteInput">
                                Site web
                            </label>

                            <input
                                type="url"
                                id="entrepriseSiteInput"
                                name="site_web"
                                maxlength="255"
                                placeholder="https://exemple.com"
                                value="<?= htmlspecialchars(
                                    $entreprise['site_web'] ?? '',
                                    ENT_QUOTES,
                                    'UTF-8'
                                ) ?>"
                            >

                        </div>


                        <div class="form-group form-full">

                            <label for="entrepriseDescriptionInput">
                                Description
                            </label>

                            <textarea
                                id="entrepriseDescriptionInput"
                                name="description"
                                rows="6"
                                maxlength="5000"
                            ><?= htmlspecialchars(
                                $entreprise['description'] ?? '',
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?></textarea>

                        </div>

                    </div>


                    <div class="entreprise-form-footer">

                        <button
                            type="button"
                            class="btn-form-cancel"
                            id="cancelEntrepriseEdit"
                        >
                            Annuler
                        </button>

                        <button
                            type="submit"
                            class="btn-form-save"
                            id="saveEntreprise"
                        >
                            <i class="fa-solid fa-floppy-disk"></i>
                            Enregistrer
                        </button>

                    </div>

                </form>

            </div>

        </div>

    <?php endif; ?>

</div>
