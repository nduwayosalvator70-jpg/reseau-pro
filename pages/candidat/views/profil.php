<?php
require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/database.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);
$pdo  = Database::connect();

$idMoi = $user['id_utilisateur'] ?? $user['id'] ?? 0;
$idCible = (int) ($_GET['id'] ?? 0);

if (!$idMoi || $idCible <= 0) {
    die("Profil introuvable.");
}

/*==========================================================
HELPERS
==========================================================*/

function photoUrl(?string $chemin, string $defaut): string
{
    return !empty($chemin) ? BASE_URL . $chemin : BASE_URL . $defaut;
}

/*==========================================================
DONNÉES DU PROFIL CONSULTÉ
==========================================================*/

$stmtProfil = $pdo->prepare("
    SELECT u.id_utilisateur, u.nom, u.prenom, u.type_utilisateur, u.statut_compte,
           p.titre_professionnel, p.biographie, p.statut_professionnel,
           a.province, a.commune
    FROM utilisateurs u
    LEFT JOIN profils p ON u.id_utilisateur = p.id_utilisateur
    LEFT JOIN adresses a ON u.id_utilisateur = a.id_utilisateur
    WHERE u.id_utilisateur = ?
");
$stmtProfil->execute([$idCible]);
$profil = $stmtProfil->fetch(PDO::FETCH_ASSOC);

if (!$profil) {
    die("Ce profil n'existe pas.");
}

$stmtAvatar = $pdo->prepare("
    SELECT chemin_fichier FROM medias_profil
    WHERE id_utilisateur = ? AND type_media = 'photo_profil' AND est_actif = 1
    ORDER BY id_media DESC LIMIT 1
");
$stmtAvatar->execute([$idCible]);
$avatar = $stmtAvatar->fetchColumn();

$stmtCover = $pdo->prepare("
    SELECT chemin_fichier FROM medias_profil
    WHERE id_utilisateur = ? AND type_media = 'photo_couverture' AND est_actif = 1
    ORDER BY id_media DESC LIMIT 1
");
$stmtCover->execute([$idCible]);
$cover = $stmtCover->fetchColumn();

$stmtExperiences = $pdo->prepare("
    SELECT * FROM experiences WHERE id_utilisateur = ? ORDER BY est_actuel DESC, date_debut DESC
");
$stmtExperiences->execute([$idCible]);
$experiences = $stmtExperiences->fetchAll(PDO::FETCH_ASSOC);

$stmtFormations = $pdo->prepare("
    SELECT f.*, u.nom_universite
    FROM formations f
    INNER JOIN universites u ON f.id_universite = u.id_universite
    WHERE f.id_utilisateur = ?
    ORDER BY f.est_en_cours DESC, f.date_debut DESC
");
$stmtFormations->execute([$idCible]);
$formations = $stmtFormations->fetchAll(PDO::FETCH_ASSOC);

$stmtCompetences = $pdo->prepare("
    SELECT uc.niveau, c.nom_competence
    FROM utilisateur_competence uc
    INNER JOIN competences c ON uc.id_competence = c.id_competence
    WHERE uc.id_utilisateur = ?
    ORDER BY c.nom_competence ASC
");
$stmtCompetences->execute([$idCible]);
$competences = $stmtCompetences->fetchAll(PDO::FETCH_ASSOC);

/*==========================================================
STATUT DE LA CONNEXION ENTRE MOI ET LE PROFIL CONSULTÉ
==========================================================*/

$statutConnexion = 'aucune'; // aucune | en_attente_envoyee | en_attente_recue | acceptee
$idConnexion = null;

if ($idCible !== $idMoi) {
    $stmtConn = $pdo->prepare("
        SELECT id_connexion, expediteur, destinataire, statut
        FROM connexions
        WHERE (expediteur = ? AND destinataire = ?) OR (expediteur = ? AND destinataire = ?)
    ");
    $stmtConn->execute([$idMoi, $idCible, $idCible, $idMoi]);
    $conn = $stmtConn->fetch(PDO::FETCH_ASSOC);

    if ($conn) {
        $idConnexion = (int) $conn['id_connexion'];
        if ($conn['statut'] === 'acceptee') {
            $statutConnexion = 'acceptee';
        } elseif ($conn['statut'] === 'en_attente') {
            $statutConnexion = ((int) $conn['expediteur'] === $idMoi)
                ? 'en_attente_envoyee'
                : 'en_attente_recue';
        }
    }
}

$estMonPropreProfil = ($idCible === $idMoi);

$photoProfil = photoUrl($avatar, "assets/images/default-avatar.png");
$photoCouverture = photoUrl($cover, "assets/images/default-cover.jpg");
?>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/profil.css">

<div class="pf-page"
     id="profilPage"
     data-id-cible="<?= $idCible ?>"
     data-est-moi="<?= $estMonPropreProfil ? '1' : '0' ?>"
     data-statut-connexion="<?= $statutConnexion ?>"
     data-id-connexion="<?= $idConnexion ?? '' ?>"
     data-connexions-url="<?= BASE_URL ?>pages/candidat/views/reseau.php"
     data-messages-url="<?= BASE_URL ?>pages/candidat/views/messages.php">

    <button class="pf-back-btn" id="pfBackBtn">
        <i class="fa-solid fa-arrow-left"></i> Retour
    </button>

    <section class="pf-hero">
        <div class="pf-cover-container">
            <img src="<?= htmlspecialchars($photoCouverture) ?>" class="pf-cover-image" alt="Couverture">
        </div>

        <div class="pf-hero-bottom">
            <div class="pf-avatar-wrapper">
                <img src="<?= htmlspecialchars($photoProfil) ?>" class="pf-avatar-image" alt="Avatar">
            </div>

            <div class="pf-identity-column">
                <h1><?= htmlspecialchars($profil['prenom'] . ' ' . $profil['nom']) ?></h1>
                <h2><?= htmlspecialchars($profil['titre_professionnel'] ?: 'Titre professionnel non renseigné') ?></h2>

                <div class="pf-identity-info">
                    <span>
                        <i class="fa-solid fa-location-dot"></i>
                        <?= htmlspecialchars($profil['commune'] ?: '-') ?>, <?= htmlspecialchars($profil['province'] ?: '-') ?>
                    </span>
                    <?php if (!empty($profil['statut_professionnel'])): ?>
                        <span class="pf-badge-status">
                            <?= ucfirst(str_replace('_', ' ', $profil['statut_professionnel'])) ?>
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <div class="pf-hero-actions" id="pfHeroActions">
                <!-- Rempli dynamiquement par profil.js selon le statut de connexion -->
            </div>
        </div>
    </section>

    <section class="pf-card">
        <div class="pf-card__header"><h2><i class="fa-solid fa-user"></i> À propos</h2></div>
        <div class="pf-card__body">
            <?php if (!empty($profil['biographie'])): ?>
                <p class="pf-bio-text"><?= nl2br(htmlspecialchars($profil['biographie'])) ?></p>
            <?php else: ?>
                <p class="pf-empty-text">Aucune biographie.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="pf-card">
        <div class="pf-card__header"><h2><i class="fa-solid fa-briefcase"></i> Expériences</h2></div>
        <div class="pf-card__body">
            <?php if (count($experiences) > 0): ?>
                <div class="pf-timeline">
                    <?php foreach ($experiences as $exp): ?>
                        <div class="pf-timeline-item">
                            <div class="pf-timeline-dot"></div>
                            <div class="pf-timeline-content">
                                <h3><?= htmlspecialchars($exp['poste']) ?></h3>
                                <h4><?= htmlspecialchars($exp['entreprise']) ?></h4>
                                <div class="pf-timeline-date">
                                    <?= htmlspecialchars($exp['date_debut']) ?> —
                                    <?= $exp['est_actuel'] ? '<span class="pf-badge-actuel">Actuel</span>' : htmlspecialchars($exp['date_fin']) ?>
                                </div>
                                <?php if (!empty($exp['description'])): ?>
                                    <p class="pf-timeline-description"><?= nl2br(htmlspecialchars($exp['description'])) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="pf-empty-text">Aucune expérience renseignée.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="pf-card">
        <div class="pf-card__header"><h2><i class="fa-solid fa-graduation-cap"></i> Formations</h2></div>
        <div class="pf-card__body">
            <?php if (count($formations) > 0): ?>
                <div class="pf-timeline">
                    <?php foreach ($formations as $f): ?>
                        <div class="pf-timeline-item">
                            <div class="pf-timeline-dot education"></div>
                            <div class="pf-timeline-content">
                                <h3><?= htmlspecialchars($f['filiere']) ?></h3>
                                <h4><?= htmlspecialchars($f['nom_universite']) ?></h4>
                                <div class="pf-timeline-date">
                                    <?= ucfirst($f['niveau']) ?> •
                                    <?= htmlspecialchars($f['date_debut']) ?> —
                                    <?= $f['est_en_cours'] ? '<span class="pf-badge-actuel">En cours</span>' : htmlspecialchars($f['date_fin']) ?>
                                </div>
                                <?php if (!empty($f['diplome_obtenu'])): ?>
                                    <div class="pf-badge-diplome">
                                        <i class="fa-solid fa-award"></i> <?= htmlspecialchars($f['diplome_obtenu']) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="pf-empty-text">Aucune formation renseignée.</p>
            <?php endif; ?>
        </div>
    </section>

    <section class="pf-card">
        <div class="pf-card__header"><h2><i class="fa-solid fa-star"></i> Compétences</h2></div>
        <div class="pf-card__body">
            <?php if (count($competences) > 0): ?>
                <div class="pf-chips-container">
                    <?php foreach ($competences as $skill): ?>
                        <div class="pf-skill-chip">
                            <span><?= htmlspecialchars($skill['nom_competence']) ?></span>
                            <span class="pf-skill-level"><?= ucfirst($skill['niveau']) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="pf-empty-text">Aucune compétence renseignée.</p>
            <?php endif; ?>
        </div>
    </section>

</div>