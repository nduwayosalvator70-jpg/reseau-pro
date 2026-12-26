"use strict";

(function () {

    let initialized = false;

    function initEntreprisePage() {

        const page = document.getElementById(
            "entrepriseRecruteurPage"
        );

        if (!page) {
            return;
        }

        if (initialized) {
            return;
        }

        initialized = true;

        const actionUrl =
            page.dataset.actionUrl;

        const modal =
            document.getElementById(
                "entrepriseEditModal"
            );

        const openButton =
            document.getElementById(
                "openEntrepriseEdit"
            );

        const closeButton =
            document.getElementById(
                "closeEntrepriseModal"
            );

        const cancelButton =
            document.getElementById(
                "cancelEntrepriseEdit"
            );

        const backdrop =
            document.getElementById(
                "closeEntrepriseModalBackdrop"
            );

        const form =
            document.getElementById(
                "entrepriseEditForm"
            );

        const alertBox =
            document.getElementById(
                "entrepriseFormAlert"
            );

        const saveButton =
            document.getElementById(
                "saveEntreprise"
            );

        const logoButton =
            document.getElementById(
                "changeEntrepriseLogo"
            );

        const logoInput =
            document.getElementById(
                "entrepriseLogoInput"
            );

        /*
        |--------------------------------------------------------------------------
        | OUVRIR MODAL
        |--------------------------------------------------------------------------
        */

        function openModal() {

            if (!modal) {
                return;
            }

            modal.classList.add("is-open");

            modal.setAttribute(
                "aria-hidden",
                "false"
            );

            document.body.classList.add(
                "entreprise-modal-open"
            );

            clearAlert();
        }

        /*
        |--------------------------------------------------------------------------
        | FERMER MODAL
        |--------------------------------------------------------------------------
        */

        function closeModal() {

            if (!modal) {
                return;
            }

            modal.classList.remove(
                "is-open"
            );

            modal.setAttribute(
                "aria-hidden",
                "true"
            );

            document.body.classList.remove(
                "entreprise-modal-open"
            );

            clearAlert();
        }

        /*
        |--------------------------------------------------------------------------
        | ALERT
        |--------------------------------------------------------------------------
        */

        function showAlert(
            message,
            type = "error"
        ) {

            if (!alertBox) {
                return;
            }

            alertBox.hidden = false;

            alertBox.className =
                "entreprise-form-alert "
                + type;

            alertBox.innerHTML = `
                <i class="fa-solid ${
                    type === "success"
                        ? "fa-circle-check"
                        : "fa-circle-exclamation"
                }"></i>
                <span>${escapeHtml(message)}</span>
            `;
        }

        function clearAlert() {

            if (!alertBox) {
                return;
            }

            alertBox.hidden = true;
            alertBox.innerHTML = "";
        }

        /*
        |--------------------------------------------------------------------------
        | ESCAPE HTML
        |--------------------------------------------------------------------------
        */

        function escapeHtml(value) {

            return String(value)
                .replaceAll("&", "&amp;")
                .replaceAll("<", "&lt;")
                .replaceAll(">", "&gt;")
                .replaceAll('"', "&quot;")
                .replaceAll("'", "&#039;");
        }

        /*
        |--------------------------------------------------------------------------
        | MODAL
        |--------------------------------------------------------------------------
        */

        if (openButton) {

            openButton.addEventListener(
                "click",
                openModal
            );
        }

        if (closeButton) {

            closeButton.addEventListener(
                "click",
                closeModal
            );
        }

        if (cancelButton) {

            cancelButton.addEventListener(
                "click",
                closeModal
            );
        }

        if (backdrop) {

            backdrop.addEventListener(
                "click",
                closeModal
            );
        }

        document.addEventListener(
            "keydown",
            function (event) {

                if (
                    event.key === "Escape"
                    && modal
                    && modal.classList.contains("is-open")
                ) {
                    closeModal();
                }

            }
        );

        /*
        |--------------------------------------------------------------------------
        | ENREGISTRER LES INFORMATIONS
        |--------------------------------------------------------------------------
        */

        if (form) {

            form.addEventListener(
                "submit",
                async function (event) {

                    event.preventDefault();

                    clearAlert();

                    const formData =
                        new FormData(form);

                    formData.set(
                        "action",
                        "update"
                    );

                    saveButton.disabled = true;

                    saveButton.innerHTML = `
                        <i class="fa-solid fa-spinner fa-spin"></i>
                        Enregistrement...
                    `;

                    try {

                        const response =
                            await fetch(
                                actionUrl,
                                {
                                    method: "POST",
                                    body: formData,
                                    credentials: "same-origin"
                                }
                            );

                        const data =
                            await response.json();

                        if (!response.ok || !data.success) {

                            throw new Error(
                                data.message
                                || "Une erreur est survenue."
                            );
                        }

                        showAlert(
                            data.message,
                            "success"
                        );

                        /*
                        |------------------------------------------------------
                        | Actualiser les informations affichées
                        |------------------------------------------------------
                        */

                        updateDisplayedCompany();

                        setTimeout(
                            function () {
                                closeModal();
                            },
                            700
                        );

                    } catch (error) {

                        console.error(
                            "Erreur entreprise :",
                            error
                        );

                        showAlert(
                            error.message
                            || "Impossible d'enregistrer les modifications.",
                            "error"
                        );

                    } finally {

                        saveButton.disabled = false;

                        saveButton.innerHTML = `
                            <i class="fa-solid fa-floppy-disk"></i>
                            Enregistrer
                        `;
                    }
                }
            );
        }

        /*
        |--------------------------------------------------------------------------
        | METTRE À JOUR L'AFFICHAGE
        |--------------------------------------------------------------------------
        */

        function updateDisplayedCompany() {

            const value = id => {

                const element =
                    document.getElementById(id);

                return element
                    ? element.value.trim()
                    : "";
            };

            const nom =
                value("entrepriseNom");

            const secteur =
                value("entrepriseSecteur");

            const description =
                value("entrepriseDescriptionInput");

            const adresse =
                value("entrepriseAdresseInput");

            const telephone =
                value("entrepriseTelephoneInput");

            const email =
                value("entrepriseEmailInput");

            const site =
                value("entrepriseSiteInput");

            const annee =
                value("entrepriseAnneeInput");

            const headerName =
                document.getElementById(
                    "entrepriseHeaderName"
                );

            if (headerName) {
                headerName.textContent =
                    nom || "Mon entreprise";
            }

            const headerSector =
                document.getElementById(
                    "entrepriseHeaderSector"
                );

            if (headerSector) {

                headerSector.innerHTML = `
                    <i class="fa-solid fa-briefcase"></i>
                    ${escapeHtml(
                        secteur || "Secteur non renseigné"
                    )}
                `;
            }

            const descriptionElement =
                document.getElementById(
                    "entrepriseDescription"
                );

            if (descriptionElement) {

                if (description) {

                    descriptionElement.innerHTML =
                        escapeHtml(description)
                            .replaceAll(
                                "\n",
                                "<br>"
                            );

                } else {

                    descriptionElement.innerHTML = `
                        <span class="entreprise-empty-value">
                            Aucune description renseignée.
                        </span>
                    `;
                }
            }

            updateText(
                "entrepriseAdresse",
                adresse || "Non renseignée"
            );

            updateText(
                "entrepriseTelephone",
                telephone || "Non renseigné"
            );

            updateText(
                "entrepriseEmail",
                email || "Non renseigné"
            );

            updateText(
                "entrepriseAnnee",
                annee || "Non renseignée"
            );

            updateSite(site);
        }

        function updateText(
            id,
            text
        ) {

            const element =
                document.getElementById(id);

            if (!element) {
                return;
            }

            element.textContent =
                text;
        }

        function updateSite(site) {

            const element =
                document.getElementById(
                    "entrepriseSite"
                );

            if (!element) {
                return;
            }

            if (!site) {

                element.textContent =
                    "Non renseigné";

                element.removeAttribute(
                    "href"
                );

                return;
            }

            element.textContent =
                site;

            element.setAttribute(
                "href",
                site
            );

            element.setAttribute(
                "target",
                "_blank"
            );

            element.setAttribute(
                "rel",
                "noopener"
            );
        }

        /*
        |--------------------------------------------------------------------------
        | LOGO
        |--------------------------------------------------------------------------
        */

        if (logoButton && logoInput) {

            logoButton.addEventListener(
                "click",
                function () {

                    logoInput.click();

                }
            );

            logoInput.addEventListener(
                "change",
                async function () {

                    const file =
                        logoInput.files[0];

                    if (!file) {
                        return;
                    }

                    const types = [
                        "image/jpeg",
                        "image/png",
                        "image/webp"
                    ];

                    if (!types.includes(file.type)) {

                        showAlert(
                            "Le logo doit être au format JPG, PNG ou WEBP.",
                            "error"
                        );

                        logoInput.value = "";

                        return;
                    }

                    if (
                        file.size
                        > 5 * 1024 * 1024
                    ) {

                        showAlert(
                            "Le logo ne doit pas dépasser 5 Mo.",
                            "error"
                        );

                        logoInput.value = "";

                        return;
                    }

                    const formData =
                        new FormData();

                    formData.append(
                        "action",
                        "upload_logo"
                    );

                    formData.append(
                        "logo",
                        file
                    );

                    logoButton.disabled = true;

                    logoButton.innerHTML = `
                        <i class="fa-solid fa-spinner fa-spin"></i>
                    `;

                    try {

                        const response =
                            await fetch(
                                actionUrl,
                                {
                                    method: "POST",
                                    body: formData,
                                    credentials: "same-origin"
                                }
                            );

                        const data =
                            await response.json();

                        if (
                            !response.ok
                            || !data.success
                        ) {
                            throw new Error(
                                data.message
                                || "Impossible de modifier le logo."
                            );
                        }

                        const preview =
                            document.getElementById(
                                "entrepriseLogoPreview"
                            );

                        if (preview) {

                            if (
                                preview.tagName
                                === "IMG"
                            ) {

                                preview.src =
                                    data.logo_url
                                    + "?t="
                                    + Date.now();

                            } else {

                                const img =
                                    document.createElement(
                                        "img"
                                    );

                                img.src =
                                    data.logo_url
                                    + "?t="
                                    + Date.now();

                                img.alt =
                                    "Logo de l'entreprise";

                                img.className =
                                    "entreprise-logo";

                                img.id =
                                    "entrepriseLogoPreview";

                                preview.replaceWith(
                                    img
                                );
                            }
                        }

                        showAlert(
                            data.message,
                            "success"
                        );

                    } catch (error) {

                        console.error(
                            "Erreur logo :",
                            error
                        );

                        showAlert(
                            error.message
                            || "Impossible de modifier le logo.",
                            "error"
                        );

                    } finally {

                        logoButton.disabled = false;

                        logoButton.innerHTML = `
                            <i class="fa-solid fa-camera"></i>
                        `;

                        logoInput.value = "";
                    }
                }
            );
        }

    }

    /*
    |--------------------------------------------------------------------------
    | EXPOSER L'INITIALISATION
    |--------------------------------------------------------------------------
    */

    window.initEntreprisePage =
        initEntreprisePage;

})();