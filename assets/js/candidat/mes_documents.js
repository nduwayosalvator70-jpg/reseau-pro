"use strict";

(function () {

    let initialized = false;

    let page = null;
    let documents = [];

    let currentFilter = "all";
    let currentSearch = "";

    let documentToDelete = null;


    /*
    |--------------------------------------------------------------------------
    | Initialisation
    |--------------------------------------------------------------------------
    */

    function initMesDocumentsPage() {

        page = document.getElementById("mesDocumentsPage");

        if (!page) {
            return;
        }

        if (initialized) {
            loadDocuments();
            return;
        }

        initialized = true;

        bindEvents();

        loadDocuments();
    }


    /*
    |--------------------------------------------------------------------------
    | Variables
    |--------------------------------------------------------------------------
    */

    function getUrl() {
        return page.dataset.url || window.location.href;
    }

    function getCsrf() {
        return page.dataset.csrf || "";
    }


    /*
    |--------------------------------------------------------------------------
    | Événements
    |--------------------------------------------------------------------------
    */

    function bindEvents() {

        const openUpload = document.getElementById("mdOpenUpload");
        const emptyUpload = document.getElementById("mdEmptyUpload");

        const closeUpload = document.getElementById("mdCloseUpload");
        const cancelUpload = document.getElementById("mdCancelUpload");

        const uploadModal = document.getElementById("mdUploadModal");

        const uploadForm = document.getElementById("mdUploadForm");

        const documentType = document.getElementById("mdDocumentType");
        const documentFile = document.getElementById("mdDocumentFile");

        const search = document.getElementById("mdSearch");

        const filters = document.querySelectorAll(".md-filter");

        const closePreview = document.getElementById("mdClosePreview");

        const cancelDelete = document.getElementById("mdCancelDelete");
        const confirmDelete = document.getElementById("mdConfirmDelete");


        if (openUpload) {
            openUpload.addEventListener("click", function () {
                openUploadModal();
            });
        }


        if (emptyUpload) {
            emptyUpload.addEventListener("click", function () {
                openUploadModal();
            });
        }


        if (closeUpload) {
            closeUpload.addEventListener("click", function () {
                closeUploadModal();
            });
        }


        if (cancelUpload) {
            cancelUpload.addEventListener("click", function () {
                closeUploadModal();
            });
        }


        if (uploadModal) {

            uploadModal
                .querySelector(".md-modal-overlay")
                ?.addEventListener("click", function () {
                    closeUploadModal();
                });

        }


        if (documentType) {

            documentType.addEventListener("change", function () {

                const principalOption =
                    document.getElementById("mdPrincipalOption");

                if (!principalOption) {
                    return;
                }

                principalOption.hidden = this.value !== "cv";

            });

        }


        if (documentFile) {

            documentFile.addEventListener("change", function () {

                const selectedFile =
                    document.getElementById("mdSelectedFile");

                if (!selectedFile) {
                    return;
                }

                if (!this.files || !this.files.length) {

                    selectedFile.textContent =
                        "Aucun fichier sélectionné";

                    return;
                }

                const file = this.files[0];

                selectedFile.textContent =
                    `${file.name} • ${formatFileSize(file.size)}`;

            });

        }


        if (uploadForm) {

            uploadForm.addEventListener("submit", function (event) {

                event.preventDefault();

                uploadDocument();

            });

        }


        if (search) {

            search.addEventListener("input", function () {

                currentSearch =
                    this.value.trim().toLowerCase();

                renderDocuments();

            });

        }


        filters.forEach(function (button) {

            button.addEventListener("click", function () {

                filters.forEach(btn =>
                    btn.classList.remove("active")
                );

                this.classList.add("active");

                currentFilter =
                    this.dataset.filter || "all";

                renderDocuments();

            });

        });


        if (closePreview) {

            closePreview.addEventListener("click", function () {
                closePreviewModal();
            });

        }


        const previewModal =
            document.getElementById("mdPreviewModal");

        if (previewModal) {

            previewModal
                .querySelector(".md-modal-overlay")
                ?.addEventListener("click", function () {
                    closePreviewModal();
                });

        }


        if (cancelDelete) {

            cancelDelete.addEventListener("click", function () {
                closeDeleteModal();
            });

        }


        if (confirmDelete) {

            confirmDelete.addEventListener("click", function () {

                if (!documentToDelete) {
                    return;
                }

                deleteDocument(documentToDelete);

            });

        }


        const confirmModal =
            document.getElementById("mdConfirmModal");

        if (confirmModal) {

            confirmModal
                .querySelector(".md-modal-overlay")
                ?.addEventListener("click", function () {
                    closeDeleteModal();
                });

        }


        document.addEventListener("keydown", function (event) {

            if (event.key !== "Escape") {
                return;
            }

            closeUploadModal();
            closePreviewModal();
            closeDeleteModal();

        });

    }


    /*
    |--------------------------------------------------------------------------
    | Chargement
    |--------------------------------------------------------------------------
    */

    async function loadDocuments() {

        try {

            const formData = new FormData();

            formData.append(
                "action",
                "list_documents"
            );

            const response = await fetch(
                getUrl(),
                {
                    method: "POST",
                    credentials: "same-origin",
                    headers: {
                        "X-Requested-With": "XMLHttpRequest"
                    },
                    body: formData
                }
            );

            const data = await response.json();

            if (!data.success) {
                throw new Error(
                    data.message ||
                    "Impossible de récupérer les documents."
                );
            }

            documents = Array.isArray(data.documents)
                ? data.documents
                : [];

            updateStats(data.stats || {});

            renderDocuments();

        } catch (error) {

            console.error(
                "Erreur loadDocuments:",
                error
            );

            showToast(
                "error",
                "Erreur",
                error.message
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Affichage
    |--------------------------------------------------------------------------
    */

    function renderDocuments() {

        const grid =
            document.getElementById("mdDocumentsGrid");

        const empty =
            document.getElementById("mdEmptyState");

        if (!grid || !empty) {
            return;
        }

        const filtered =
            documents.filter(function (document) {

                const matchesFilter =
                    currentFilter === "all" ||
                    document.type_document === currentFilter;

                const name =
                    String(
                        document.nom_fichier || ""
                    ).toLowerCase();

                const matchesSearch =
                    !currentSearch ||
                    name.includes(currentSearch);

                return matchesFilter && matchesSearch;

            });


        if (!filtered.length) {

            grid.innerHTML = "";

            empty.hidden = false;

            return;
        }

        empty.hidden = true;


        grid.innerHTML = filtered
            .map(createDocumentCard)
            .join("");


        grid.querySelectorAll(
            "[data-action='preview']"
        ).forEach(function (button) {

            button.addEventListener(
                "click",
                function () {

                    const id =
                        Number(this.dataset.id);

                    const document =
                        findDocument(id);

                    if (document) {
                        openPreview(document);
                    }

                }
            );

        });


        grid.querySelectorAll(
            "[data-action='principal']"
        ).forEach(function (button) {

            button.addEventListener(
                "click",
                function () {

                    const id =
                        Number(this.dataset.id);

                    setPrincipal(id);

                }
            );

        });


        grid.querySelectorAll(
            "[data-action='delete']"
        ).forEach(function (button) {

            button.addEventListener(
                "click",
                function () {

                    const id =
                        Number(this.dataset.id);

                    openDeleteModal(id);

                }
            );

        });

    }


    /*
    |--------------------------------------------------------------------------
    | Carte
    |--------------------------------------------------------------------------
    */

    function createDocumentCard(document) {

        const typeLabel =
            getTypeLabel(document.type_document);

        const icon =
            getDocumentIcon(
                document.type_document,
                document.extension_fichier
            );

        const date =
            formatDate(document.created_at);

        const size =
            formatFileSize(document.taille_fichier);


        return `
            <article class="md-document-card">

                <div class="md-card-top">

                    <div class="md-file-icon ${getIconClass(document.extension_fichier)}">
                        <i class="${icon}"></i>
                    </div>

                    <div class="md-card-menu">

                        <button
                            type="button"
                            class="md-card-more"
                            title="Options"
                            aria-label="Options"
                        >
                            <i class="fa-solid fa-ellipsis-vertical"></i>
                        </button>

                    </div>

                </div>


                <div class="md-card-body">

                    <div class="md-card-title-row">

                        <h3 title="${escapeHtml(document.nom_fichier)}">
                            ${escapeHtml(document.nom_fichier)}
                        </h3>

                        ${
                            document.est_principal
                                ? `
                                    <span class="md-principal-badge">
                                        <i class="fa-solid fa-star"></i>
                                        Principal
                                    </span>
                                  `
                                : ""
                        }

                    </div>


                    <div class="md-card-type">
                        ${escapeHtml(typeLabel)}
                    </div>


                    <div class="md-card-meta">

                        <span>
                            <i class="fa-regular fa-calendar"></i>
                            ${escapeHtml(date)}
                        </span>

                        <span>
                            <i class="fa-solid fa-hard-drive"></i>
                            ${escapeHtml(size)}
                        </span>

                    </div>

                </div>


                <div class="md-card-actions">

                    ${
                        document.previewable
                            ? `
                                <button
                                    type="button"
                                    class="md-card-action"
                                    data-action="preview"
                                    data-id="${document.id_document}"
                                    title="Aperçu"
                                >
                                    <i class="fa-regular fa-eye"></i>
                                    Aperçu
                                </button>
                              `
                            : ""
                    }


                    <a
                        href="${escapeHtml(document.url)}"
                        class="md-card-action"
                        download
                        title="Télécharger"
                    >
                        <i class="fa-solid fa-download"></i>
                        Télécharger
                    </a>


                    ${
                        document.type_document === "cv" &&
                        !document.est_principal
                            ? `
                                <button
                                    type="button"
                                    class="md-card-action md-principal-action"
                                    data-action="principal"
                                    data-id="${document.id_document}"
                                    title="Définir comme CV principal"
                                >
                                    <i class="fa-regular fa-star"></i>
                                    Principal
                                </button>
                              `
                            : ""
                    }


                    <button
                        type="button"
                        class="md-card-action md-delete-action"
                        data-action="delete"
                        data-id="${document.id_document}"
                        title="Supprimer"
                    >
                        <i class="fa-regular fa-trash-can"></i>
                        Supprimer
                    </button>

                </div>

            </article>
        `;

    }


    /*
    |--------------------------------------------------------------------------
    | Upload
    |--------------------------------------------------------------------------
    */

    async function uploadDocument() {

        const form =
            document.getElementById("mdUploadForm");

        const submitButton =
            document.getElementById("mdSubmitUpload");

        const progress =
            document.getElementById("mdUploadProgress");

        const progressBar =
            document.getElementById("mdProgressBar");

        const progressText =
            document.getElementById("mdProgressText");


        if (!form) {
            return;
        }

        const fileInput =
            document.getElementById("mdDocumentFile");

        if (
            !fileInput ||
            !fileInput.files ||
            !fileInput.files.length
        ) {

            showToast(
                "warning",
                "Fichier manquant",
                "Veuillez sélectionner un document."
            );

            return;
        }


        const file = fileInput.files[0];

        const maxSize =
            5 * 1024 * 1024;

        if (file.size > maxSize) {

            showToast(
                "warning",
                "Fichier trop volumineux",
                "La taille maximale est de 5 Mo."
            );

            return;
        }


        const extension =
            file.name
                .split(".")
                .pop()
                .toLowerCase();

        if (!["pdf", "doc", "docx"].includes(extension)) {

            showToast(
                "warning",
                "Format non autorisé",
                "Utilisez uniquement PDF, DOC ou DOCX."
            );

            return;
        }


        const formData =
            new FormData(form);

        formData.append(
            "action",
            "upload_document"
        );

        formData.append(
            "csrf_token",
            getCsrf()
        );


        submitButton.disabled = true;

        if (progress) {
            progress.hidden = false;
        }

        if (progressBar) {
            progressBar.style.width = "30%";
        }

        if (progressText) {
            progressText.textContent =
                "Envoi du document...";
        }


        try {

            const response =
                await fetch(
                    getUrl(),
                    {
                        method: "POST",
                        credentials: "same-origin",
                        headers: {
                            "X-Requested-With": "XMLHttpRequest"
                        },
                        body: formData
                    }
                );


            if (progressBar) {
                progressBar.style.width = "80%";
            }


            const data =
                await response.json();


            if (!data.success) {

                throw new Error(
                    data.message ||
                    "Impossible d'ajouter le document."
                );

            }


            if (progressBar) {
                progressBar.style.width = "100%";
            }


            documents =
                Array.isArray(data.documents)
                    ? data.documents
                    : [];


            updateStatsFromDocuments();

            renderDocuments();

            closeUploadModal();

            form.reset();

            const selectedFile =
                document.getElementById("mdSelectedFile");

            if (selectedFile) {
                selectedFile.textContent =
                    "Aucun fichier sélectionné";
            }


            const principalOption =
                document.getElementById("mdPrincipalOption");

            if (principalOption) {
                principalOption.hidden = true;
            }


            showToast(
                "success",
                "Document ajouté",
                data.message ||
                "Votre document a été ajouté avec succès."
            );


        } catch (error) {

            console.error(
                "Erreur uploadDocument:",
                error
            );

            showToast(
                "error",
                "Erreur",
                error.message
            );

        } finally {

            submitButton.disabled = false;

            setTimeout(function () {

                if (progress) {
                    progress.hidden = true;
                }

                if (progressBar) {
                    progressBar.style.width = "0%";
                }

            }, 400);

        }

    }


    /*
    |--------------------------------------------------------------------------
    | CV principal
    |--------------------------------------------------------------------------
    */

    async function setPrincipal(idDocument) {

        const formData =
            new FormData();

        formData.append(
            "action",
            "set_principal"
        );

        formData.append(
            "id_document",
            String(idDocument)
        );

        formData.append(
            "csrf_token",
            getCsrf()
        );


        try {

            const response =
                await fetch(
                    getUrl(),
                    {
                        method: "POST",
                        credentials: "same-origin",
                        headers: {
                            "X-Requested-With": "XMLHttpRequest"
                        },
                        body: formData
                    }
                );


            const data =
                await response.json();


            if (!data.success) {

                throw new Error(
                    data.message ||
                    "Impossible de modifier le CV principal."
                );

            }


            documents =
                Array.isArray(data.documents)
                    ? data.documents
                    : [];


            updateStatsFromDocuments();

            renderDocuments();


            showToast(
                "success",
                "CV principal",
                data.message ||
                "Votre CV principal a été mis à jour."
            );


        } catch (error) {

            console.error(
                "Erreur setPrincipal:",
                error
            );

            showToast(
                "error",
                "Erreur",
                error.message
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Suppression
    |--------------------------------------------------------------------------
    */

    function openDeleteModal(idDocument) {

        documentToDelete =
            Number(idDocument);

        const modal =
            document.getElementById("mdConfirmModal");

        if (!modal) {
            return;
        }

        modal.classList.add("show");

        modal.setAttribute(
            "aria-hidden",
            "false"
        );

    }


    function closeDeleteModal() {

        const modal =
            document.getElementById("mdConfirmModal");

        if (modal) {

            modal.classList.remove("show");

            modal.setAttribute(
                "aria-hidden",
                "true"
            );

        }

        documentToDelete = null;

    }


    async function deleteDocument(idDocument) {

        const formData =
            new FormData();

        formData.append(
            "action",
            "delete_document"
        );

        formData.append(
            "id_document",
            String(idDocument)
        );

        formData.append(
            "csrf_token",
            getCsrf()
        );


        const confirmButton =
            document.getElementById("mdConfirmDelete");

        if (confirmButton) {
            confirmButton.disabled = true;
        }


        try {

            const response =
                await fetch(
                    getUrl(),
                    {
                        method: "POST",
                        credentials: "same-origin",
                        headers: {
                            "X-Requested-With": "XMLHttpRequest"
                        },
                        body: formData
                    }
                );


            const data =
                await response.json();


            if (!data.success) {

                throw new Error(
                    data.message ||
                    "Impossible de supprimer le document."
                );

            }


            documents =
                Array.isArray(data.documents)
                    ? data.documents
                    : [];


            updateStatsFromDocuments();

            renderDocuments();

            closeDeleteModal();


            showToast(
                "success",
                "Document supprimé",
                data.message ||
                "Le document a été supprimé."
            );


        } catch (error) {

            console.error(
                "Erreur deleteDocument:",
                error
            );

            showToast(
                "error",
                "Suppression impossible",
                error.message
            );

        } finally {

            if (confirmButton) {
                confirmButton.disabled = false;
            }

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Aperçu
    |--------------------------------------------------------------------------
    */

    function openPreview(document) {

        if (!document.previewable) {
            return;
        }

        const modal =
            document.getElementById("mdPreviewModal");

        const frame =
            document.getElementById("mdPreviewFrame");

        const title =
            document.getElementById("mdPreviewTitle");


        if (!modal || !frame) {
            return;
        }


        if (title) {
            title.textContent =
                document.nom_fichier ||
                "Document";
        }


        frame.src =
            document.url;


        modal.classList.add("show");

        modal.setAttribute(
            "aria-hidden",
            "false"
        );

    }


    function closePreviewModal() {

        const modal =
            document.getElementById("mdPreviewModal");

        const frame =
            document.getElementById("mdPreviewFrame");


        if (frame) {
            frame.src = "";
        }


        if (modal) {

            modal.classList.remove("show");

            modal.setAttribute(
                "aria-hidden",
                "true"
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Modal upload
    |--------------------------------------------------------------------------
    */

    function openUploadModal() {

        const modal =
            document.getElementById("mdUploadModal");

        if (!modal) {
            return;
        }

        modal.classList.add("show");

        modal.setAttribute(
            "aria-hidden",
            "false"
        );


        setTimeout(function () {

            document
                .getElementById("mdDocumentType")
                ?.focus();

        }, 100);

    }


    function closeUploadModal() {

        const modal =
            document.getElementById("mdUploadModal");

        if (!modal) {
            return;
        }

        modal.classList.remove("show");

        modal.setAttribute(
            "aria-hidden",
            "true"
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Stats
    |--------------------------------------------------------------------------
    */

    function updateStats(stats) {

        const total =
            document.getElementById("mdTotalDocuments");

        const cv =
            document.getElementById("mdTotalCv");

        const others =
            document.getElementById("mdTotalOthers");


        if (total) {
            total.textContent =
                Number(stats.total || 0);
        }

        if (cv) {
            cv.textContent =
                Number(stats.cv || 0);
        }

        if (others) {
            others.textContent =
                Number(stats.autres || 0);
        }

    }


    function updateStatsFromDocuments() {

        const total =
            documents.length;

        const cv =
            documents.filter(
                document =>
                    document.type_document === "cv"
            ).length;


        updateStats({
            total,
            cv,
            autres: total - cv
        });

    }


    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    function findDocument(id) {

        return documents.find(
            document =>
                Number(document.id_document) ===
                Number(id)
        );

    }


    function getTypeLabel(type) {

        const labels = {
            cv: "CV",
            diplome: "Diplôme",
            certificat_travail: "Certificat de travail",
            attestation_stage: "Attestation de stage",
            lettre_recommandation: "Lettre de recommandation",
            carte_identite: "Carte d’identité",
            autre: "Autre"
        };

        return labels[type] || "Document";

    }


    function getDocumentIcon(type, extension) {

        if (extension === "pdf") {
            return "fa-solid fa-file-pdf";
        }

        if (extension === "doc" || extension === "docx") {
            return "fa-solid fa-file-word";
        }

        if (type === "cv") {
            return "fa-solid fa-file-user";
        }

        return "fa-solid fa-file-lines";

    }


    function getIconClass(extension) {

        if (extension === "pdf") {
            return "pdf";
        }

        if (
            extension === "doc" ||
            extension === "docx"
        ) {
            return "word";
        }

        return "generic";

    }


    function formatFileSize(bytes) {

        bytes = Number(bytes || 0);

        if (bytes <= 0) {
            return "Taille inconnue";
        }

        const units = [
            "o",
            "Ko",
            "Mo",
            "Go"
        ];

        let index = 0;
        let size = bytes;

        while (
            size >= 1024 &&
            index < units.length - 1
        ) {

            size /= 1024;
            index++;

        }

        return `${size.toFixed(index === 0 ? 0 : 1)} ${units[index]}`;

    }


    function formatDate(dateString) {

        if (!dateString) {
            return "Date inconnue";
        }

        const date =
            new Date(
                dateString.replace(" ", "T")
            );

        if (Number.isNaN(date.getTime())) {
            return dateString;
        }

        return date.toLocaleDateString(
            "fr-FR",
            {
                day: "2-digit",
                month: "short",
                year: "numeric"
            }
        );

    }


    function escapeHtml(value) {

        return String(value ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");

    }


    /*
    |--------------------------------------------------------------------------
    | Toast
    |--------------------------------------------------------------------------
    */

    function showToast(
        type,
        title,
        message
    ) {

        const container =
            document.getElementById(
                "mdToastContainer"
            );

        if (!container) {
            return;
        }


        const iconMap = {
            success: "fa-circle-check",
            error: "fa-circle-xmark",
            warning: "fa-triangle-exclamation",
            info: "fa-circle-info"
        };


        const toast =
            document.createElement("div");

        toast.className =
            `md-toast ${type}`;


        toast.innerHTML = `

            <div class="md-toast-icon">
                <i class="fa-solid ${iconMap[type] || iconMap.info}"></i>
            </div>

            <div class="md-toast-content">

                <strong>
                    ${escapeHtml(title)}
                </strong>

                <span>
                    ${escapeHtml(message)}
                </span>

            </div>

            <button
                type="button"
                class="md-toast-close"
                aria-label="Fermer"
            >
                <i class="fa-solid fa-xmark"></i>
            </button>

        `;


        container.appendChild(toast);


        toast
            .querySelector(".md-toast-close")
            ?.addEventListener(
                "click",
                function () {
                    removeToast(toast);
                }
            );


        requestAnimationFrame(function () {
            toast.classList.add("show");
        });


        setTimeout(function () {
            removeToast(toast);
        }, 4500);

    }


    function removeToast(toast) {

        if (!toast) {
            return;
        }

        toast.classList.remove("show");

        setTimeout(function () {

            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }

        }, 250);

    }


    /*
    |--------------------------------------------------------------------------
    | Exposition globale
    |--------------------------------------------------------------------------
    */

    window.initMesDocumentsPage =
        initMesDocumentsPage;


    /*
    |--------------------------------------------------------------------------
    | Initialisation
    |--------------------------------------------------------------------------
    */

    if (document.readyState === "loading") {

        document.addEventListener(
            "DOMContentLoaded",
            initMesDocumentsPage
        );

    } else {

        initMesDocumentsPage();

    }

})();