<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idUtilisateur = $user['id_utilisateur'] ?? $user['id'];

if (!$idUtilisateur) {
    die("Utilisateur introuvable.");
}

$isAjax = (
    !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
);

$message = "";
$typeMessage = "success";

/*==========================================================
CRÉATION DU PROFIL SI ABSENT
==========================================================*/
$check = $pdo->prepare("SELECT id_profil FROM profils WHERE id_utilisateur = ?");
$check->execute([$idUtilisateur]);

if (!$check->fetch()) {
    $pdo->prepare("INSERT INTO profils (id_utilisateur) VALUES (?)")
        ->execute([$idUtilisateur]);
}

/*==========================================================
CRÉATION DE L'ADRESSE SI ABSENTE
==========================================================*/
$check = $pdo->prepare("SELECT id_utilisateur FROM adresses WHERE id_utilisateur = ?");
$check->execute([$idUtilisateur]);

if (!$check->fetch()) {
    $pdo->prepare("INSERT INTO adresses (id_utilisateur) VALUES (?)")
        ->execute([$idUtilisateur]);
}

/*==========================================================
DOSSIER UPLOAD
==========================================================*/
$uploadDirFs  = __DIR__ . "/../../../uploads/profils/";
$uploadDirWeb = "uploads/profils/";

if (!is_dir($uploadDirFs)) {
    mkdir($uploadDirFs, 0755, true);
}

$extensionsAutorisees = ['jpg', 'jpeg', 'png', 'webp'];
$tailleMaxOctets = 5 * 1024 * 1024; // 5 Mo

/*==========================================================
TRAITEMENT DES ACTIONS
==========================================================*/
if ($_SERVER['REQUEST_METHOD'] === "POST") {

    $action = $_POST['action'] ?? "";

    try {

        /*======================================================
        IDENTITÉ
        ======================================================*/
        if ($action === "update_identity") {

            $nom      = trim($_POST['nom'] ?? '');
            $prenom   = trim($_POST['prenom'] ?? '');
            $titre    = trim($_POST['titre_professionnel'] ?? '');
            $province = trim($_POST['province'] ?? '');
            $commune  = trim($_POST['commune'] ?? '');
            $statut   = $_POST['statut_professionnel'] ?? 'cherche_emploi';

            if ($nom === '' || $prenom === '') {
                throw new Exception("Le nom et le prénom sont obligatoires.");
            }

            $pdo->beginTransaction();

            $pdo->prepare("UPDATE utilisateurs SET nom = ?, prenom = ? WHERE id_utilisateur = ?")
                ->execute([$nom, $prenom, $idUtilisateur]);

            $pdo->prepare("UPDATE profils SET titre_professionnel = ?, statut_professionnel = ? WHERE id_utilisateur = ?")
                ->execute([$titre, $statut, $idUtilisateur]);

            $pdo->prepare("UPDATE adresses SET province = ?, commune = ? WHERE id_utilisateur = ?")
                ->execute([$province, $commune, $idUtilisateur]);

            $pdo->commit();

            $message = "Identité mise à jour avec succès.";
        }

        /*======================================================
        BIOGRAPHIE
        ======================================================*/
        elseif ($action === "update_bio") {

            $bio = trim($_POST['biographie'] ?? '');

            $pdo->prepare("UPDATE profils SET biographie = ? WHERE id_utilisateur = ?")
                ->execute([$bio, $idUtilisateur]);

            $message = "Biographie mise à jour avec succès.";
        }

        /*======================================================
        UPLOAD AVATAR
        ======================================================*/
        elseif ($action === "upload_avatar") {

            if (empty($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Aucune image valide reçue.");
            }

            $file = $_FILES['avatar'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $extensionsAutorisees, true)) {
                throw new Exception("Format d'image non autorisé (jpg, jpeg, png, webp uniquement).");
            }

            if ($file['size'] > $tailleMaxOctets) {
                throw new Exception("L'image dépasse la taille maximale de 5 Mo.");
            }

            $nomFichier = "avatar_" . $idUtilisateur . "_" . uniqid() . "." . $ext;
            $cheminFs   = $uploadDirFs . $nomFichier;
            $cheminWeb  = $uploadDirWeb . $nomFichier;

            if (!move_uploaded_file($file['tmp_name'], $cheminFs)) {
                throw new Exception("Erreur lors de l'enregistrement du fichier.");
            }

            $pdo->beginTransaction();

            $pdo->prepare("
                UPDATE medias_profil
                SET est_actif = 0
                WHERE id_utilisateur = ? AND type_media = 'photo_profil'
            ")->execute([$idUtilisateur]);

            $pdo->prepare("
                INSERT INTO medias_profil
                    (id_utilisateur, type_media, nom_fichier, chemin_fichier, taille_fichier, est_actif)
                VALUES (?, 'photo_profil', ?, ?, ?, 1)
            ")->execute([$idUtilisateur, $nomFichier, $cheminWeb, $file['size']]);

            $pdo->commit();

            $message = "Photo de profil mise à jour.";
        }

        /*======================================================
        UPLOAD COUVERTURE
        ======================================================*/
        elseif ($action === "upload_cover") {

            if (empty($_FILES['cover']) || $_FILES['cover']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Aucune image valide reçue.");
            }

            $file = $_FILES['cover'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if (!in_array($ext, $extensionsAutorisees, true)) {
                throw new Exception("Format d'image non autorisé (jpg, jpeg, png, webp uniquement).");
            }

            if ($file['size'] > $tailleMaxOctets) {
                throw new Exception("L'image dépasse la taille maximale de 5 Mo.");
            }

            $nomFichier = "cover_" . $idUtilisateur . "_" . uniqid() . "." . $ext;
            $cheminFs   = $uploadDirFs . $nomFichier;
            $cheminWeb  = $uploadDirWeb . $nomFichier;

            if (!move_uploaded_file($file['tmp_name'], $cheminFs)) {
                throw new Exception("Erreur lors de l'enregistrement du fichier.");
            }

            $pdo->beginTransaction();

            $pdo->prepare("
                UPDATE medias_profil
                SET est_actif = 0
                WHERE id_utilisateur = ? AND type_media = 'photo_couverture'
            ")->execute([$idUtilisateur]);

            $pdo->prepare("
                INSERT INTO medias_profil
                    (id_utilisateur, type_media, nom_fichier, chemin_fichier, taille_fichier, est_actif)
                VALUES (?, 'photo_couverture', ?, ?, ?, 1)
            ")->execute([$idUtilisateur, $nomFichier, $cheminWeb, $file['size']]);

            $pdo->commit();

            $message = "Photo de couverture mise à jour.";
        }

        /*======================================================
        AJOUT EXPÉRIENCE
        ======================================================*/
        elseif ($action === "add_experience") {

            $poste       = trim($_POST['poste'] ?? '');
            $entreprise  = trim($_POST['entreprise'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $dateDebut   = $_POST['date_debut'] ?: null;
            $dateFin     = $_POST['date_fin'] ?: null;
            $actuel      = isset($_POST['est_actuel']) ? 1 : 0;

            if ($poste === '' || $entreprise === '') {
                throw new Exception("Le poste et l'entreprise sont obligatoires.");
            }

            if ($actuel) {
                $dateFin = null;
            }

            $pdo->prepare("
                INSERT INTO experiences
                    (id_utilisateur, poste, entreprise, description, date_debut, date_fin, est_actuel)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ")->execute([$idUtilisateur, $poste, $entreprise, $description, $dateDebut, $dateFin, $actuel]);

            $message = "Expérience ajoutée avec succès.";
        }

        /*======================================================
        MODIFICATION EXPÉRIENCE
        ======================================================*/
        elseif ($action === "update_experience") {

            $id          = (int) ($_POST['id_experience'] ?? 0);
            $poste       = trim($_POST['poste'] ?? '');
            $entreprise  = trim($_POST['entreprise'] ?? '');
            $description = trim($_POST['description'] ?? '');
            $dateDebut   = $_POST['date_debut'] ?: null;
            $dateFin     = $_POST['date_fin'] ?: null;
            $actuel      = isset($_POST['est_actuel']) ? 1 : 0;

            if ($id <= 0) {
                throw new Exception("Expérience introuvable.");
            }

            if ($actuel) {
                $dateFin = null;
            }

            $pdo->prepare("
                UPDATE experiences
                SET poste = ?, entreprise = ?, description = ?, date_debut = ?, date_fin = ?, est_actuel = ?
                WHERE id_experience = ? AND id_utilisateur = ?
            ")->execute([$poste, $entreprise, $description, $dateDebut, $dateFin, $actuel, $id, $idUtilisateur]);

            $message = "Expérience modifiée avec succès.";
        }

        /*======================================================
        SUPPRESSION EXPÉRIENCE
        ======================================================*/
        elseif ($action === "delete_experience") {

            $id = (int) ($_POST['id'] ?? 0);

            $pdo->prepare("
                DELETE FROM experiences
                WHERE id_experience = ? AND id_utilisateur = ?
            ")->execute([$id, $idUtilisateur]);

            $message = "Expérience supprimée avec succès.";
        }

        /*======================================================
        AJOUT FORMATION
        ======================================================*/
        elseif ($action === "add_formation") {

            $idUniversite = (int) ($_POST['id_universite'] ?? 0);
            $filiere      = trim($_POST['filiere'] ?? '');
            $niveau       = $_POST['niveau'] ?? 'licence';
            $diplome      = trim($_POST['diplome_obtenu'] ?? '');
            $dateDebut    = $_POST['date_debut'] ?: null;
            $dateFin      = $_POST['date_fin'] ?: null;
            $encours      = isset($_POST['est_en_cours']) ? 1 : 0;

            if ($idUniversite <= 0 || $filiere === '') {
                throw new Exception("L'université et la filière sont obligatoires.");
            }

            if ($encours) {
                $dateFin = null;
            }

            $pdo->prepare("
                INSERT INTO formations
                    (id_utilisateur, id_universite, filiere, niveau, diplome_obtenu, date_debut, date_fin, est_en_cours)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([$idUtilisateur, $idUniversite, $filiere, $niveau, $diplome, $dateDebut, $dateFin, $encours]);

            $message = "Formation ajoutée avec succès.";
        }

        /*======================================================
        MODIFICATION FORMATION
        ======================================================*/
        elseif ($action === "update_formation") {

            $id           = (int) ($_POST['id_formation'] ?? 0);
            $idUniversite = (int) ($_POST['id_universite'] ?? 0);
            $filiere      = trim($_POST['filiere'] ?? '');
            $niveau       = $_POST['niveau'] ?? 'licence';
            $diplome      = trim($_POST['diplome_obtenu'] ?? '');
            $dateDebut    = $_POST['date_debut'] ?: null;
            $dateFin      = $_POST['date_fin'] ?: null;
            $encours      = isset($_POST['est_en_cours']) ? 1 : 0;

            if ($id <= 0) {
                throw new Exception("Formation introuvable.");
            }

            if ($encours) {
                $dateFin = null;
            }

            $pdo->prepare("
                UPDATE formations
                SET id_universite = ?, filiere = ?, niveau = ?, diplome_obtenu = ?, date_debut = ?, date_fin = ?, est_en_cours = ?
                WHERE id_formation = ? AND id_utilisateur = ?
            ")->execute([$idUniversite, $filiere, $niveau, $diplome, $dateDebut, $dateFin, $encours, $id, $idUtilisateur]);

            $message = "Formation modifiée avec succès.";
        }

        /*======================================================
        SUPPRESSION FORMATION
        ======================================================*/
        elseif ($action === "delete_formation") {

            $id = (int) ($_POST['id'] ?? 0);

            $pdo->prepare("
                DELETE FROM formations
                WHERE id_formation = ? AND id_utilisateur = ?
            ")->execute([$id, $idUtilisateur]);

            $message = "Formation supprimée avec succès.";
        }

        /*======================================================
        AJOUT COMPÉTENCE
        ======================================================*/
        elseif ($action === "add_skill") {

            $idCompetence = (int) ($_POST['id_competence'] ?? 0);
            $niveau       = $_POST['niveau'] ?? 'debutant';

            if ($idCompetence <= 0) {
                throw new Exception("Veuillez sélectionner une compétence.");
            }

            $check = $pdo->prepare("
                SELECT 1 FROM utilisateur_competence
                WHERE id_utilisateur = ? AND id_competence = ?
            ");
            $check->execute([$idUtilisateur, $idCompetence]);

            if (!$check->fetch()) {
                $pdo->prepare("
                    INSERT INTO utilisateur_competence (id_utilisateur, id_competence, niveau)
                    VALUES (?, ?, ?)
                ")->execute([$idUtilisateur, $idCompetence, $niveau]);
            }

            $message = "Compétence ajoutée avec succès.";
        }

        /*======================================================
        SUPPRESSION COMPÉTENCE
        ======================================================*/
        elseif ($action === "delete_skill") {

            $idCompetence = (int) ($_POST['id'] ?? 0);

            $pdo->prepare("
                DELETE FROM utilisateur_competence
                WHERE id_utilisateur = ? AND id_competence = ?
            ")->execute([$idUtilisateur, $idCompetence]);

            $message = "Compétence supprimée avec succès.";
        }

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $typeMessage = "error";
        $message = $e->getMessage();
    }

    // Réponse JSON si la requête vient du JS (fetch), sinon on continue le rendu normal
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => $typeMessage === 'success',
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/*==========================================================
CHARGEMENT DES DONNÉES
==========================================================*/

$stmtProfil = $pdo->prepare("
    SELECT
        u.id_utilisateur, u.nom, u.prenom, u.email, u.telephone,
        u.type_utilisateur, u.statut_compte,
        p.titre_professionnel, p.biographie, p.statut_professionnel, p.visibilite,
        a.province, a.commune, a.pays
    FROM utilisateurs u
    LEFT JOIN profils p ON u.id_utilisateur = p.id_utilisateur
    LEFT JOIN adresses a ON u.id_utilisateur = a.id_utilisateur
    WHERE u.id_utilisateur = ?
");
$stmtProfil->execute([$idUtilisateur]);
$profil = $stmtProfil->fetch(PDO::FETCH_ASSOC);

/*=============================
PHOTO PROFIL ACTIVE
=============================*/
$stmtAvatar = $pdo->prepare("
    SELECT chemin_fichier FROM medias_profil
    WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
    ORDER BY id_media DESC LIMIT 1
");
$stmtAvatar->execute([$idUtilisateur]);
$avatar = $stmtAvatar->fetch(PDO::FETCH_ASSOC);

/*=============================
PHOTO COUVERTURE ACTIVE
=============================*/
$stmtCover = $pdo->prepare("
    SELECT chemin_fichier FROM medias_profil
    WHERE id_utilisateur = ? AND type_media = 'photo_couverture' AND est_actif = 1
    ORDER BY id_media DESC LIMIT 1
");
$stmtCover->execute([$idUtilisateur]);
$cover = $stmtCover->fetch(PDO::FETCH_ASSOC);

/*=============================
EXPÉRIENCES
=============================*/
$stmtExperiences = $pdo->prepare("
    SELECT * FROM experiences
    WHERE id_utilisateur = ?
    ORDER BY est_actuel DESC, date_debut DESC
");
$stmtExperiences->execute([$idUtilisateur]);
$experiences = $stmtExperiences->fetchAll(PDO::FETCH_ASSOC);

/*=============================
FORMATIONS
=============================*/
$stmtFormations = $pdo->prepare("
    SELECT f.*, u.nom_universite
    FROM formations f
    INNER JOIN universites u ON f.id_universite = u.id_universite
    WHERE f.id_utilisateur = ?
    ORDER BY f.est_en_cours DESC, f.date_debut DESC
");
$stmtFormations->execute([$idUtilisateur]);
$formations = $stmtFormations->fetchAll(PDO::FETCH_ASSOC);

/*=============================
COMPÉTENCES DU CANDIDAT
=============================*/
$stmtCompetences = $pdo->prepare("
    SELECT uc.id_competence, uc.niveau, c.nom_competence
    FROM utilisateur_competence uc
    INNER JOIN competences c ON uc.id_competence = c.id_competence
    WHERE uc.id_utilisateur = ?
    ORDER BY c.nom_competence ASC
");
$stmtCompetences->execute([$idUtilisateur]);
$competences = $stmtCompetences->fetchAll(PDO::FETCH_ASSOC);

/*=============================
COMPÉTENCES DISPONIBLES (non encore ajoutées)
=============================*/
$stmtCompetencesDispo = $pdo->prepare("
    SELECT id_competence, nom_competence
    FROM competences
    WHERE id_competence NOT IN (
        SELECT id_competence FROM utilisateur_competence WHERE id_utilisateur = ?
    )
    ORDER BY nom_competence ASC
");
$stmtCompetencesDispo->execute([$idUtilisateur]);
$competencesDisponibles = $stmtCompetencesDispo->fetchAll(PDO::FETCH_ASSOC);

/*=============================
UNIVERSITÉS
=============================*/
$universites = $pdo->query("SELECT * FROM universites ORDER BY nom_universite ASC")
    ->fetchAll(PDO::FETCH_ASSOC);

/*=============================
STATISTIQUES (COUNT)
=============================*/
$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM experiences WHERE id_utilisateur = ?");
$stmtCount->execute([$idUtilisateur]);
$nbExperiences = (int) $stmtCount->fetchColumn();

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM formations WHERE id_utilisateur = ?");
$stmtCount->execute([$idUtilisateur]);
$nbFormations = (int) $stmtCount->fetchColumn();

$stmtCount = $pdo->prepare("SELECT COUNT(*) FROM utilisateur_competence WHERE id_utilisateur = ?");
$stmtCount->execute([$idUtilisateur]);
$nbCompetences = (int) $stmtCount->fetchColumn();

/*=============================
URLS PHOTOS
=============================*/
$photoProfil = !empty($avatar['chemin_fichier'])
    ? BASE_URL . $avatar['chemin_fichier']
    : BASE_URL . "assets/images/default-avatar.png";

$photoCouverture = !empty($cover['chemin_fichier'])
    ? BASE_URL . $cover['chemin_fichier']
    : BASE_URL . "assets/images/default-cover.jpg";

?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/me.css">

<div class="me-page" id="mePage" data-view-url="<?= BASE_URL ?>pages/candidat/views/me.php">

    <div class="me-alert-wrap" id="meAlertWrap">
        <?php if (!empty($message)): ?>
            <div class="me-alert <?= $typeMessage ?>">
                <i class="fa-solid <?= $typeMessage === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
                <span><?= htmlspecialchars($message) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <!-- ======================= HERO PROFIL ======================= -->
    <section class="hero-profile">

        <div class="cover-container">
            <img src="<?= htmlspecialchars($photoCouverture) ?>" class="cover-image" alt="Couverture">
            <button class="cover-camera openModal" data-modal="coverModal" title="Changer la couverture">
                <i class="fa-solid fa-camera"></i>
            </button>
        </div>

        <div class="hero-bottom">

            <div class="avatar-wrapper">
                <img src="<?= htmlspecialchars($photoProfil) ?>" class="avatar-image" alt="Avatar">
                <button class="avatar-camera openModal" data-modal="avatarModal" title="Changer la photo de profil">
                    <i class="fa-solid fa-camera"></i>
                </button>
            </div>

            <div class="identity-column">
                <div class="identity-top">
                    <h1><?= htmlspecialchars($profil['prenom'] . ' ' . $profil['nom']) ?></h1>
                    <span class="badge-compte <?= htmlspecialchars($profil['statut_compte']) ?>">
                        <?= ucfirst(str_replace('_', ' ', $profil['statut_compte'])) ?>
                    </span>
                </div>

                <h2><?= htmlspecialchars($profil['titre_professionnel'] ?: 'Titre professionnel non renseigné') ?></h2>

                <div class="identity-info">
                    <span><i class="fa-solid fa-location-dot"></i>
                        <?= htmlspecialchars($profil['commune'] ?: '-') ?>, <?= htmlspecialchars($profil['province'] ?: '-') ?>
                    </span>
                    <span class="badge-status">
                        <?= ucfirst(str_replace('_', ' ', $profil['statut_professionnel'] ?: 'non défini')) ?>
                    </span>
                </div>
            </div>

            <div class="hero-actions">
                <button class="btn-primary openModal" data-modal="identityModal">
                    <i class="fa-solid fa-user-pen"></i> Modifier identité
                </button>
            </div>

        </div>

        <div class="hero-stats">
            <div class="stat-box">
                <span class="stat-value"><?= $nbExperiences ?></span>
                <span class="stat-label">Expériences</span>
            </div>
            <div class="stat-box">
                <span class="stat-value"><?= $nbFormations ?></span>
                <span class="stat-label">Formations</span>
            </div>
            <div class="stat-box">
                <span class="stat-value"><?= $nbCompetences ?></span>
                <span class="stat-label">Compétences</span>
            </div>
        </div>

    </section>

    <!-- ======================= À PROPOS ======================= -->
    <section class="me-card">
        <div class="me-card__header">
            <h2><i class="fa-solid fa-user"></i> À propos</h2>
            <button class="btn-light openModal" data-modal="bioModal">Modifier</button>
        </div>
        <div class="me-card__body">
            <?php if (!empty($profil['biographie'])): ?>
                <p class="bio-text"><?= nl2br(htmlspecialchars($profil['biographie'])) ?></p>
            <?php else: ?>
                <p class="empty-text">Aucune biographie.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ======================= EXPÉRIENCES ======================= -->
    <section class="me-card">
        <div class="me-card__header">
            <h2><i class="fa-solid fa-briefcase"></i> Expériences</h2>
            <button class="btn-primary" id="btnAddExperience">
                <i class="fa-solid fa-plus"></i> Ajouter une expérience
            </button>
        </div>

        <div class="me-card__body">
            <?php if (count($experiences) > 0): ?>
                <div class="timeline">
                    <?php foreach ($experiences as $exp): ?>
                        <div class="timeline-item">
                            <div class="timeline-dot"></div>
                            <div class="timeline-content">
                                <div class="timeline-top">
                                    <div>
                                        <h3><?= htmlspecialchars($exp['poste']) ?></h3>
                                        <h4><?= htmlspecialchars($exp['entreprise']) ?></h4>
                                    </div>
                                    <div class="timeline-actions">
                                        <button
                                            class="btn-icon btn-edit-experience"
                                            data-id="<?= $exp['id_experience'] ?>"
                                            data-poste="<?= htmlspecialchars($exp['poste']) ?>"
                                            data-entreprise="<?= htmlspecialchars($exp['entreprise']) ?>"
                                            data-description="<?= htmlspecialchars($exp['description']) ?>"
                                            data-debut="<?= htmlspecialchars($exp['date_debut']) ?>"
                                            data-fin="<?= htmlspecialchars($exp['date_fin']) ?>"
                                            data-actuel="<?= $exp['est_actuel'] ?>"
                                            title="Modifier">
                                            <i class="fa-solid fa-pen"></i>
                                        </button>
                                        <button
                                            class="btn-icon danger btn-delete"
                                            data-action="delete_experience"
                                            data-id="<?= $exp['id_experience'] ?>"
                                            data-confirm="Supprimer cette expérience ?"
                                            title="Supprimer">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="timeline-date">
                                    <?= htmlspecialchars($exp['date_debut']) ?> —
                                    <?= $exp['est_actuel'] ? '<span class="badge-actuel">Actuel</span>' : htmlspecialchars($exp['date_fin']) ?>
                                </div>

                                <?php if (!empty($exp['description'])): ?>
                                    <p class="timeline-description"><?= nl2br(htmlspecialchars($exp['description'])) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty-text">Aucune expérience ajoutée pour le moment.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ======================= FORMATIONS ======================= -->
    <section class="me-card">
        <div class="me-card__header">
            <h2><i class="fa-solid fa-graduation-cap"></i> Formations</h2>
            <button class="btn-primary" id="btnAddFormation">
                <i class="fa-solid fa-plus"></i> Ajouter
            </button>
        </div>

        <div class="me-card__body">
            <?php if (count($formations) > 0): ?>
                <div class="timeline">
                    <?php foreach ($formations as $f): ?>
                        <div class="timeline-item">
                            <div class="timeline-dot education"></div>
                            <div class="timeline-content">
                                <div class="timeline-top">
                                    <div>
                                        <h3><?= htmlspecialchars($f['filiere']) ?></h3>
                                        <h4><?= htmlspecialchars($f['nom_universite']) ?></h4>
                                    </div>
                                    <div class="timeline-actions">
                                        <button
                                            class="btn-icon btn-edit-formation"
                                            data-id="<?= $f['id_formation'] ?>"
                                            data-universite="<?= $f['id_universite'] ?>"
                                            data-filiere="<?= htmlspecialchars($f['filiere']) ?>"
                                            data-niveau="<?= htmlspecialchars($f['niveau']) ?>"
                                            data-diplome="<?= htmlspecialchars($f['diplome_obtenu']) ?>"
                                            data-debut="<?= htmlspecialchars($f['date_debut']) ?>"
                                            data-fin="<?= htmlspecialchars($f['date_fin']) ?>"
                                            data-encours="<?= $f['est_en_cours'] ?>"
                                            title="Modifier">
                                            <i class="fa-solid fa-pen"></i>
                                        </button>
                                        <button
                                            class="btn-icon danger btn-delete"
                                            data-action="delete_formation"
                                            data-id="<?= $f['id_formation'] ?>"
                                            data-confirm="Supprimer cette formation ?"
                                            title="Supprimer">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                </div>

                                <div class="timeline-date">
                                    <?= ucfirst($f['niveau']) ?> •
                                    <?= htmlspecialchars($f['date_debut']) ?> —
                                    <?= $f['est_en_cours'] ? '<span class="badge-actuel">En cours</span>' : htmlspecialchars($f['date_fin']) ?>
                                </div>

                                <?php if (!empty($f['diplome_obtenu'])): ?>
                                    <div class="badge-diplome">
                                        <i class="fa-solid fa-award"></i> <?= htmlspecialchars($f['diplome_obtenu']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty-text">Aucune formation ajoutée pour le moment.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ======================= COMPÉTENCES ======================= -->
    <section class="me-card">
        <div class="me-card__header">
            <h2><i class="fa-solid fa-star"></i> Compétences</h2>
            <button class="btn-primary openModal" data-modal="skillModal">
                <i class="fa-solid fa-plus"></i> Ajouter une compétence
            </button>
        </div>

        <div class="me-card__body">
            <?php if (count($competences) > 0): ?>
                <div class="chips-container">
                    <?php foreach ($competences as $skill): ?>
                        <div class="skill-chip">
                            <span class="skill-chip__name"><?= htmlspecialchars($skill['nom_competence']) ?></span>
                            <span class="skill-chip__level"><?= ucfirst($skill['niveau']) ?></span>
                            <button
                                class="skill-chip__remove btn-delete"
                                data-action="delete_skill"
                                data-id="<?= $skill['id_competence'] ?>"
                                data-confirm="Supprimer cette compétence ?"
                                title="Supprimer">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="empty-text">Aucune compétence ajoutée pour le moment.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ======================= MODAL IDENTITÉ ======================= -->
    <div class="modal" id="identityModal">
        <div class="modal-content large">
            <div class="modal-header">
                <h2>Modifier l'identité</h2>
                <button class="closeModal">&times;</button>
            </div>
            <form class="ajax-form" data-reload="1">
                <input type="hidden" name="action" value="update_identity">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Nom</label>
                        <input type="text" name="nom" value="<?= htmlspecialchars($profil['nom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Prénom</label>
                        <input type="text" name="prenom" value="<?= htmlspecialchars($profil['prenom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Titre professionnel</label>
                        <input type="text" name="titre_professionnel" value="<?= htmlspecialchars($profil['titre_professionnel']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Province</label>
                        <input type="text" name="province" value="<?= htmlspecialchars($profil['province']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Commune</label>
                        <input type="text" name="commune" value="<?= htmlspecialchars($profil['commune']) ?>">
                    </div>
                    <div class="form-group">
                        <label>Statut professionnel</label>
                        <select name="statut_professionnel">
                            <?php
                            $statuts = [
                                'cherche_emploi' => 'Cherche emploi',
                                'employe'        => 'Employé',
                                'freelance'      => 'Freelance',
                                'etudiant'       => 'Étudiant',
                            ];
                            foreach ($statuts as $val => $label):
                            ?>
                                <option value="<?= $val ?>" <?= $profil['statut_professionnel'] === $val ? 'selected' : '' ?>>
                                    <?= $label ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-light closeModal">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================= MODAL BIOGRAPHIE ======================= -->
    <div class="modal" id="bioModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Modifier la biographie</h2>
                <button class="closeModal">&times;</button>
            </div>
            <form class="ajax-form" data-reload="1">
                <input type="hidden" name="action" value="update_bio">
                <div class="form-group">
                    <textarea name="biographie" rows="8" placeholder="Parlez de vous..."><?= htmlspecialchars($profil['biographie']) ?></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-light closeModal">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================= MODAL AVATAR ======================= -->
    <div class="modal" id="avatarModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Changer la photo de profil</h2>
                <button class="closeModal">&times;</button>
            </div>
            <form class="ajax-form" data-reload="1" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_avatar">
                <div class="upload-preview-wrap">
                    <img id="avatarPreview" src="<?= htmlspecialchars($photoProfil) ?>" alt="Aperçu">
                </div>
                <div class="form-group">
                    <label>Choisir une image</label>
                    <input type="file" name="avatar" id="avatarInput" accept=".jpg,.jpeg,.png,.webp" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-light closeModal">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================= MODAL COUVERTURE ======================= -->
    <div class="modal" id="coverModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Changer la photo de couverture</h2>
                <button class="closeModal">&times;</button>
            </div>
            <form class="ajax-form" data-reload="1" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload_cover">
                <div class="upload-preview-wrap cover">
                    <img id="coverPreview" src="<?= htmlspecialchars($photoCouverture) ?>" alt="Aperçu">
                </div>
                <div class="form-group">
                    <label>Choisir une image</label>
                    <input type="file" name="cover" id="coverInput" accept=".jpg,.jpeg,.png,.webp" required>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-light closeModal">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================= MODAL EXPÉRIENCE (ajout + édition) ======================= -->
    <div class="modal" id="experienceModal">
        <div class="modal-content large">
            <div class="modal-header">
                <h2 id="experienceModalTitle">Ajouter une expérience</h2>
                <button class="closeModal">&times;</button>
            </div>
            <form class="ajax-form" data-reload="1" id="experienceForm">
                <input type="hidden" name="action" value="add_experience" id="experienceAction">
                <input type="hidden" name="id_experience" id="experienceId" value="">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Poste</label>
                        <input type="text" name="poste" id="experiencePoste" required>
                    </div>
                    <div class="form-group">
                        <label>Entreprise</label>
                        <input type="text" name="entreprise" id="experienceEntreprise" required>
                    </div>
                    <div class="form-group">
                        <label>Date début</label>
                        <input type="date" name="date_debut" id="experienceDebut">
                    </div>
                    <div class="form-group">
                        <label>Date fin</label>
                        <input type="date" name="date_fin" id="experienceFin">
                    </div>
                </div>
                <div class="form-group">
                    <label>Description</label>
                    <textarea name="description" id="experienceDescription" rows="5"></textarea>
                </div>
                <label class="checkbox">
                    <input type="checkbox" name="est_actuel" id="experienceActuel" value="1">
                    J'occupe actuellement ce poste
                </label>
                <div class="modal-footer">
                    <button type="button" class="btn-light closeModal">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================= MODAL FORMATION (ajout + édition) ======================= -->
    <div class="modal" id="formationModal">
        <div class="modal-content large">
            <div class="modal-header">
                <h2 id="formationModalTitle">Ajouter une formation</h2>
                <button class="closeModal">&times;</button>
            </div>
            <form class="ajax-form" data-reload="1" id="formationForm">
                <input type="hidden" name="action" value="add_formation" id="formationAction">
                <input type="hidden" name="id_formation" id="formationId" value="">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Université</label>
                        <select name="id_universite" id="formationUniversite" required>
                            <option value="">Sélectionner</option>
                            <?php foreach ($universites as $u): ?>
                                <option value="<?= $u['id_universite'] ?>"><?= htmlspecialchars($u['nom_universite']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Filière</label>
                        <input type="text" name="filiere" id="formationFiliere" required>
                    </div>
                    <div class="form-group">
                        <label>Niveau</label>
                        <select name="niveau" id="formationNiveau">
                            <option value="licence">Licence</option>
                            <option value="master">Master</option>
                            <option value="doctorat">Doctorat</option>
                            <option value="bts">BTS</option>
                            <option value="certificat">Certificat</option>
                            <option value="autre">Autre</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Diplôme obtenu</label>
                        <input type="text" name="diplome_obtenu" id="formationDiplome">
                    </div>
                    <div class="form-group">
                        <label>Date début</label>
                        <input type="date" name="date_debut" id="formationDebut">
                    </div>
                    <div class="form-group">
                        <label>Date fin</label>
                        <input type="date" name="date_fin" id="formationFin">
                    </div>
                </div>
                <label class="checkbox">
                    <input type="checkbox" name="est_en_cours" id="formationEnCours" value="1">
                    Formation en cours
                </label>
                <div class="modal-footer">
                    <button type="button" class="btn-light closeModal">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================= MODAL COMPÉTENCE ======================= -->
    <div class="modal" id="skillModal">
        <div class="modal-content">
            <div class="modal-header">
                <h2>Ajouter une compétence</h2>
                <button class="closeModal">&times;</button>
            </div>
            <form class="ajax-form" data-reload="1">
                <input type="hidden" name="action" value="add_skill">
                <div class="form-group">
                    <label>Compétence</label>
                    <select name="id_competence" required>
                        <option value="">Sélectionner</option>
                        <?php foreach ($competencesDisponibles as $c): ?>
                            <option value="<?= $c['id_competence'] ?>"><?= htmlspecialchars($c['nom_competence']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (count($competencesDisponibles) === 0): ?>
                        <small class="form-hint">Vous avez déjà ajouté toutes les compétences disponibles.</small>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label>Niveau</label>
                    <select name="niveau">
                        <option value="debutant">Débutant</option>
                        <option value="intermediaire">Intermédiaire</option>
                        <option value="avance">Avancé</option>
                        <option value="expert">Expert</option>
                    </select>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn-light closeModal">Annuler</button>
                    <button type="submit" class="btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>

</div>

<script src="<?= BASE_URL ?>assets/js/candidat/me.js"></script>