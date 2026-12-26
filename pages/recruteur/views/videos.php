<?php
/* Vue "Vidéos" — Fragment injecté dans mainContent (recruteur) */
$startId = (int) ($_GET['start_id'] ?? 0);
$baseUrl = defined('BASE_URL') ? BASE_URL : '/reseau/';
?>
<div class="vd-page" id="videosPage"
     data-view-url="<?= htmlspecialchars($baseUrl . 'pages/candidat/actions/videos.php') ?>"
     data-start-id="<?= $startId ?>">

    <button type="button" class="vd-back-btn" id="vdBackBtn" aria-label="Retour">
        <i class="fa-solid fa-arrow-left"></i>
    </button>

    <div class="vd-tag-filter-banner" id="vdTagFilterBanner" style="display:none;">
        <span class="vd-tag-filter-label">🏷️ Filtré par <strong id="vdTagFilterSlug"></strong></span>
        <button type="button" class="vd-tag-filter-clear" id="vdClearTagFilter">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <div class="vd-loader" id="vdInitialLoader">
        <div class="vd-spinner"></div>
    </div>

    <div class="vd-feed" id="vdFeed"></div>

    <div class="vd-loader-bottom" id="vdLoaderBottom" style="display:none;">
        <div class="vd-spinner"></div>
    </div>

    <div class="vd-end" id="vdEnd" style="display:none;">
        <i class="fa-solid fa-check-circle"></i>
        <p>Vous avez tout vu !</p>
    </div>

    <button type="button" class="vd-sound-btn" id="vdSoundBtn" aria-label="Activer le son">
        <i class="fa-solid fa-volume-xmark"></i>
    </button>
</div>