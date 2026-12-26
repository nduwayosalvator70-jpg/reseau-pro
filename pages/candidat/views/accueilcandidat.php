<?php
declare(strict_types=1);

require_once __DIR__ . "/../../../config/config.php";
require_once __DIR__ . "/../../../config/check_auth.php";

$user = checkAuth(['candidat']);

$idUtilisateur = (int) ($user['id_utilisateur'] ?? $user['id'] ?? 0);

if ($idUtilisateur <= 0) {
    http_response_code(403);
    exit('Utilisateur introuvable.');
}

$nomComplet = trim(($user['prenom'] ?? '') . ' ' . ($user['nom'] ?? ''));
if ($nomComplet === '') $nomComplet = 'Candidat';

$photoUtilisateur = $user['photo'] ?? $user['photo_profil'] ?? $user['chemin_photo'] ?? '';
$photoUtilisateur = is_string($photoUtilisateur) ? trim($photoUtilisateur) : '';

if ($photoUtilisateur !== '') {
    if (!preg_match('#^(https?:)?//#i', $photoUtilisateur)) {
        $photoUtilisateur = BASE_URL . ltrim($photoUtilisateur, '/');
    }
} else {
    $photoUtilisateur = BASE_URL . 'assets/images/default-avatar.png';
}

$nomCompletEsc = htmlspecialchars($nomComplet, ENT_QUOTES, 'UTF-8');
$photoUtilisateurEsc = htmlspecialchars($photoUtilisateur, ENT_QUOTES, 'UTF-8');

$viewUrl = BASE_URL . 'pages/candidat/actions/accueilcandidat.php';
$viewUrlEsc = htmlspecialchars($viewUrl, ENT_QUOTES, 'UTF-8');
?>

<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/candidat/accueilcandidat.css">

<div class="ac-page" id="accueilPage"
     data-view-url="<?= $viewUrlEsc ?>"
     data-ma-photo="<?= $photoUtilisateurEsc ?>"
     data-mon-nom="<?= $nomCompletEsc ?>">

    <main class="ac-feed-col">

        <div class="ac-create-post">
            <div class="ac-create-post__top">
                <img src="<?= $photoUtilisateurEsc ?>" class="ac-avatar" alt="">
                <button type="button" class="ac-create-post__trigger" id="acCreatePostTrigger">
                    Partagez une actualité, une réussite, une question...
                </button>
            </div>

            <div class="ac-create-post__actions">
                <button type="button" class="ac-create-post__action" data-type="image" id="acAddImageBtn">
                    <i class="fa-regular fa-image"></i> Photo
                </button>
                <button type="button" class="ac-create-post__action" data-type="video" id="acAddVideoBtn">
                    <i class="fa-solid fa-video"></i> Vidéo
                </button>
                <button type="button" class="ac-create-post__action" data-type="document" id="acAddDocBtn">
                    <i class="fa-solid fa-file"></i> Document
                </button>
            </div>

            <input
                type="file"
                id="acMediaInput"
                hidden
                multiple
                accept=".jpg,.jpeg,.png,.webp,.gif,.mp4,.webm,.mov,.m4v,.ogv,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt"
            >
        </div>

        <div class="ac-feed" id="acFeed"></div>

        <div class="ac-feed-loader" id="acFeedLoader">
            <div class="ac-skeleton-post"></div>
            <div class="ac-skeleton-post"></div>
        </div>

        <div class="ac-feed-end" id="acFeedEnd" style="display:none;">
            Vous avez tout vu pour le moment.
        </div>

    </main>

    <aside class="ac-sidebar-col">
        <div class="ac-sidebar-sticky" id="acSidebar"></div>
    </aside>

    <div class="ac-modal" id="acCreatePostModal">
        <div class="ac-modal-content ac-modal-content--large">
            <div class="ac-modal-header">
                <h2>Créer une publication</h2>
                <button type="button" class="ac-icon-btn ac-closeModal">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="ac-modal-body">
                <div class="ac-composer-top">
                    <img src="<?= $photoUtilisateurEsc ?>" class="ac-avatar" alt="">
                    <div>
                        <strong><?= $nomCompletEsc ?></strong>
                        <select id="acVisibilitySelect" class="ac-visibility-select">
                            <option value="public">🌐 Public</option>
                            <option value="connexions">👥 Connexions uniquement</option>
                        </select>
                    </div>
                </div>

                <div class="ac-composer-input-wrap">
                    <textarea id="acComposerTextarea" placeholder="Exprimez-vous..." rows="6"></textarea>
                </div>

                <div class="ac-composer-preview" id="acComposerPreview"></div>

                <div class="ac-modal-footer">
                    <button type="button" class="ac-btn-light ac-closeModal">Annuler</button>
                    <button type="button" class="ac-btn-primary" id="acPublishBtn" disabled>Publier</button>
                </div>
            </div>
        </div>
    </div>

    <div class="ac-modal" id="acShareModal">
        <div class="ac-modal-content">
            <div class="ac-modal-header">
                <h2>Partager cette publication</h2>
                <button type="button" class="ac-icon-btn ac-closeModal">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="ac-modal-body">
                <textarea id="acShareCommentTextarea"
                          placeholder="Ajoutez un commentaire (facultatif)..."
                          rows="3"></textarea>

                <div class="ac-modal-footer">
                    <button type="button" class="ac-btn-light ac-closeModal">Annuler</button>
                    <button type="button" class="ac-btn-primary" id="acShareConfirmBtn">Partager</button>
                </div>
            </div>
        </div>
    </div>

    <div class="ac-modal" id="acConfirmModal">
        <div class="ac-modal-content">
            <div class="ac-modal-header">
                <h2 id="acConfirmTitle">Confirmation</h2>
                <button type="button" class="ac-icon-btn ac-closeModal">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="ac-modal-body">
                <p id="acConfirmMessage" class="ac-confirm-message"></p>
                <div class="ac-modal-footer">
                    <button type="button" class="ac-btn-light ac-closeModal">Annuler</button>
                    <button type="button" class="ac-btn-primary" id="acConfirmOkBtn">Confirmer</button>
                </div>
            </div>
        </div>
    </div>

    <div class="ac-lightbox" id="acLightbox">
        <button type="button" class="ac-lightbox-close" id="acLightboxClose">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <button type="button" class="ac-lightbox-nav ac-lightbox-prev" id="acLightboxPrev">
            <i class="fa-solid fa-chevron-left"></i>
        </button>
        <img src="" id="acLightboxImg" alt="">
        <button type="button" class="ac-lightbox-nav ac-lightbox-next" id="acLightboxNext">
            <i class="fa-solid fa-chevron-right"></i>
        </button>
    </div>

    <div class="ac-toast-container" id="acToastContainer"></div>

</div>

<script src="<?= BASE_URL ?>assets/js/candidat/accueilcandidat.js"></script>