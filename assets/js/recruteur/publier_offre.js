"use strict";

(function () {

    let initialized = false;

    let postIndex = 0;

    let toastTimer = null;


    /*
    |--------------------------------------------------------------------------
    | Initialisation
    |--------------------------------------------------------------------------
    */

    function initPublierOffrePage() {

        const page =
            document.getElementById("publierOffrePage");

        if (!page) {
            return;
        }

        /*
        | Évite les doubles initialisations
        */

        if (page.dataset.initialized === "1") {
            return;
        }

        page.dataset.initialized = "1";

        initialized = true;


        /*
        |--------------------------------------------------------------------------
        | Données
        |--------------------------------------------------------------------------
        */

        let competences = [];

        let documents = {};

        try {

            competences =
                JSON.parse(
                    page.dataset.competences || "[]"
                );

        } catch (error) {

            competences = [];
        }


        try {

            documents =
                JSON.parse(
                    page.dataset.documents || "{}"
                );

        } catch (error) {

            documents = {};
        }


        page._publierOffreData = {
            competences,
            documents
        };


        /*
        |--------------------------------------------------------------------------
        | Références
        |--------------------------------------------------------------------------
        */

        const form =
            document.getElementById(
                "publierOffreForm"
            );

        if (!form) {
            return;
        }

        const postsContainer =
            document.getElementById(
                "postsContainer"
            );

        const addPostButton =
            document.getElementById(
                "addPost"
            );

        const summaryPostCount =
            document.getElementById(
                "summaryPostCount"
            );

        const dateInput =
            document.getElementById(
                "date_limite"
            );


        /*
        |--------------------------------------------------------------------------
        | Date minimale
        |--------------------------------------------------------------------------
        */

        if (dateInput) {

            const tomorrow =
                new Date();

            tomorrow.setDate(
                tomorrow.getDate() + 1
            );

            dateInput.min =
                formatDate(tomorrow);
        }


        /*
        |--------------------------------------------------------------------------
        | Premier poste
        |--------------------------------------------------------------------------
        */

        addPost();


        /*
        |--------------------------------------------------------------------------
        | Bouton ajouter poste
        |--------------------------------------------------------------------------
        */

        if (addPostButton) {

            addPostButton.addEventListener(
                "click",
                function () {

                    addPost();

                    const cards =
                        postsContainer.querySelectorAll(
                            ".post-card"
                        );

                    const lastCard =
                        cards[cards.length - 1];

                    if (lastCard) {

                        lastCard.scrollIntoView({
                            behavior: "smooth",
                            block: "start"
                        });
                    }
                }
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Compteurs
        |--------------------------------------------------------------------------
        */

        setupCounter(
            document.getElementById("titre"),
            document.getElementById("titreCounter")
        );

        setupCounter(
            document.getElementById("description"),
            document.getElementById("descriptionCounter")
        );


        /*
        |--------------------------------------------------------------------------
        | Submit
        |--------------------------------------------------------------------------
        */

        form.addEventListener(
            "submit",
            async function (event) {

                event.preventDefault();

                clearAllErrors();

                const validation =
                    validateForm(form);

                if (!validation.valid) {

                    showToast(
                        "error",
                        "Formulaire incomplet",
                        "Veuillez corriger les informations indiquées."
                    );

                    if (validation.firstElement) {

                        validation.firstElement.scrollIntoView({
                            behavior: "smooth",
                            block: "center"
                        });
                    }

                    return;
                }


                await submitForm(
                    form,
                    page
                );
            }
        );


        /*
        |--------------------------------------------------------------------------
        | Navigation
        |--------------------------------------------------------------------------
        */

        page.addEventListener(
            "click",
            function (event) {

                const routeElement =
                    event.target.closest(
                        "[data-route]"
                    );

                if (!routeElement) {
                    return;
                }

                const route =
                    routeElement.dataset.route;

                if (!route) {
                    return;
                }

                navigateTo(
                    route
                );
            }
        );


        /*
        |--------------------------------------------------------------------------
        | Toast close
        |--------------------------------------------------------------------------
        */

        const toastClose =
            page.querySelector(
                ".publier-toast-close"
            );

        if (toastClose) {

            toastClose.addEventListener(
                "click",
                hideToast
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Fonctions internes
        |--------------------------------------------------------------------------
        */


        function addPost() {

            const index =
                postIndex++;

            const card =
                createPostCard(
                    index,
                    competences,
                    documents
                );

            postsContainer.insertAdjacentHTML(
                "beforeend",
                card
            );

            updatePostNumbers();

            updateSummary();

            setupPostCard(
                postsContainer.querySelector(
                    `.post-card[data-post-index="${index}"]`
                )
            );
        }


        function createPostCard(
            index,
            competenceList,
            documentList
        ) {

            const competenceHtml =
                createCompetencesHtml(
                    index,
                    competenceList
                );

            const documentHtml =
                createDocumentsHtml(
                    index,
                    documentList
                );

            return `
                <article
                    class="post-card"
                    data-post-index="${index}"
                >

                    <div class="post-card-header">

                        <div class="post-card-title">

                            <span class="post-number">
                                POSTE ${index + 1}
                            </span>

                            <h3>
                                Nouveau poste
                            </h3>

                        </div>

                        <button
                            type="button"
                            class="remove-post"
                            data-remove-post
                            aria-label="Supprimer le poste"
                        >
                            ×
                        </button>

                    </div>


                    <div class="post-card-body">


                        <!-- Informations du poste -->

                        <div class="post-subsection">

                            <div class="subsection-heading">

                                <div class="subsection-icon">
                                    1
                                </div>

                                <div>
                                    <h4>
                                        Informations du poste
                                    </h4>

                                    <p>
                                        Définissez le profil recherché.
                                    </p>
                                </div>

                            </div>


                            <div class="form-grid">


                                <div class="form-group full-width">

                                    <label>
                                        Titre du poste
                                        <span class="required">*</span>
                                    </label>

                                    <input
                                        type="text"
                                        name="postes[${index}][titre_poste]"
                                        maxlength="150"
                                        class="post-title-input"
                                        placeholder="Ex. Développeur PHP Junior"
                                    >

                                    <div
                                        class="field-help post-title-counter"
                                    >
                                        0 / 150
                                    </div>

                                    <div
                                        class="field-error"
                                        data-post-error="titre_poste"
                                    ></div>

                                </div>


                                <div class="form-group">

                                    <label>
                                        Nombre de candidats recherchés
                                        <span class="required">*</span>
                                    </label>

                                    <input
                                        type="number"
                                        name="postes[${index}][nombre_de_candidats_voulus]"
                                        min="1"
                                        max="100000"
                                        step="1"
                                        value="1"
                                    >

                                    <div
                                        class="field-error"
                                        data-post-error="nombre_de_candidats_voulus"
                                    ></div>

                                </div>


                                <div class="form-group">

                                    <label>
                                        Niveau d'expérience
                                        <span class="required">*</span>
                                    </label>

                                    <select
                                        name="postes[${index}][niveau_experience]"
                                    >

                                        <option value="debutant">
                                            Débutant
                                        </option>

                                        <option value="junior">
                                            Junior
                                        </option>

                                        <option value="intermediaire">
                                            Intermédiaire
                                        </option>

                                        <option value="senior">
                                            Senior
                                        </option>

                                        <option value="expert">
                                            Expert
                                        </option>

                                    </select>

                                    <div
                                        class="field-error"
                                        data-post-error="niveau_experience"
                                    ></div>

                                </div>


                                <div class="form-group full-width">

                                    <label>
                                        Description du poste
                                    </label>

                                    <textarea
                                        name="postes[${index}][description]"
                                        rows="5"
                                        maxlength="5000"
                                        placeholder="Décrivez le rôle, les responsabilités et les objectifs..."
                                        class="post-description"
                                    ></textarea>

                                    <div
                                        class="field-help post-description-counter"
                                    >
                                        0 / 5000
                                    </div>

                                    <div
                                        class="field-error"
                                        data-post-error="description"
                                    ></div>

                                </div>


                                <div class="form-group full-width">

                                    <label>
                                        Profil recherché
                                    </label>

                                    <textarea
                                        name="postes[${index}][profil_recherche]"
                                        rows="5"
                                        maxlength="5000"
                                        placeholder="Formation, expérience, qualités, connaissances..."
                                        class="post-profile"
                                    ></textarea>

                                    <div
                                        class="field-help post-profile-counter"
                                    >
                                        0 / 5000
                                    </div>

                                    <div
                                        class="field-error"
                                        data-post-error="profil_recherche"
                                    ></div>

                                </div>

                            </div>

                        </div>


                        <!-- Compétences -->

                        <div class="post-subsection">

                            <div class="subsection-heading">

                                <div class="subsection-icon">
                                    2
                                </div>

                                <div>
                                    <h4>
                                        Compétences recherchées
                                    </h4>

                                    <p>
                                        Les compétences sont propres à ce poste.
                                    </p>
                                </div>

                            </div>


                            <div class="competences-list">

                                ${
                                    competenceHtml
                                }

                            </div>


                            <div class="custom-competence-area">

                                <button
                                    type="button"
                                    class="custom-competence-toggle"
                                    data-toggle-custom
                                >
                                    ＋ Ajouter une compétence personnalisée
                                </button>


                                <div
                                    class="custom-competence-box"
                                    data-custom-box
                                    hidden
                                >

                                    <div class="custom-competence-list"
                                         data-custom-list>
                                    </div>

                                    <button
                                        type="button"
                                        class="btn-add-custom"
                                        data-add-custom
                                    >
                                        ＋ Ajouter une compétence
                                    </button>

                                </div>

                            </div>


                            <div
                                class="field-error post-competence-error"
                                data-post-error="competences"
                            ></div>

                        </div>


                        <!-- Documents -->

                        <div class="post-subsection">

                            <div class="subsection-heading">

                                <div class="subsection-icon">
                                    3
                                </div>

                                <div>
                                    <h4>
                                        Documents requis
                                    </h4>

                                    <p>
                                        Choisissez les documents que le candidat
                                        devra fournir pour ce poste.
                                    </p>
                                </div>

                            </div>


                            <div
                                class="documents-container"
                                data-documents-container
                            >

                                ${
                                    documentHtml
                                }

                            </div>


                            <button
                                type="button"
                                class="btn-add-document"
                                data-add-document
                            >
                                ＋ Ajouter un document requis
                            </button>

                        </div>

                    </div>

                </article>
            `;
        }


        function createCompetencesHtml(
            index,
            competenceList
        ) {

            if (
                !Array.isArray(
                    competenceList
                ) ||
                competenceList.length === 0
            ) {

                return `
                    <div class="empty-competences">
                        Aucune compétence disponible.
                        Vous pouvez ajouter une compétence personnalisée.
                    </div>
                `;
            }


            return competenceList.map(
                function (competence) {

                    return `
                        <label class="competence-option">

                            <input
                                type="checkbox"
                                name="postes[${index}][competences][]"
                                value="${escapeHtml(
                                    competence.id_competence
                                )}"
                            >

                            <span class="competence-check">
                                ✓
                            </span>

                            <span class="competence-name">
                                ${escapeHtml(
                                    competence.nom_competence
                                )}
                            </span>

                        </label>
                    `;
                }
            ).join("");
        }


        function createDocumentsHtml(
            index,
            documentList
        ) {

            const firstType =
                Object.keys(
                    documentList
                )[0] || "cv";

            return createDocumentRow(
                index,
                0,
                documentList,
                firstType,
                true
            );
        }


        function createDocumentRow(
            index,
            documentIndex,
            documentList,
            selectedType = "cv",
            obligatoire = true
        ) {

            const options =
                Object.entries(
                    documentList
                ).map(
                    function ([value, label]) {

                        return `
                            <option
                                value="${escapeHtml(value)}"
                                ${value === selectedType ? "selected" : ""}
                            >
                                ${escapeHtml(label)}
                            </option>
                        `;
                    }
                ).join("");


            return `
                <div
                    class="document-row"
                    data-document-row
                >

                    <select
                        name="postes[${index}][documents][${documentIndex}][type_document]"
                        class="document-select"
                    >
                        ${options}
                    </select>


                    <label class="document-required">

                        <input
                            type="checkbox"
                            name="postes[${index}][documents][${documentIndex}][obligatoire]"
                            value="1"
                            ${obligatoire ? "checked" : ""}
                        >

                        <span>
                            Obligatoire
                        </span>

                    </label>


                    <button
                        type="button"
                        class="remove-document"
                        data-remove-document
                        aria-label="Supprimer le document"
                    >
                        ×
                    </button>

                </div>
            `;
        }


        function setupPostCard(card) {

            if (!card) {
                return;
            }


            /*
            |--------------------------------------------------------------------------
            | Titre
            |--------------------------------------------------------------------------
            */

            setupCounter(
                card.querySelector(
                    ".post-title-input"
                ),
                card.querySelector(
                    ".post-title-counter"
                )
            );


            /*
            |--------------------------------------------------------------------------
            | Description
            |--------------------------------------------------------------------------
            */

            setupCounter(
                card.querySelector(
                    ".post-description"
                ),
                card.querySelector(
                    ".post-description-counter"
                )
            );


            /*
            |--------------------------------------------------------------------------
            | Profil
            |--------------------------------------------------------------------------
            */

            setupCounter(
                card.querySelector(
                    ".post-profile"
                ),
                card.querySelector(
                    ".post-profile-counter"
                )
            );


            /*
            |--------------------------------------------------------------------------
            | Suppression poste
            |--------------------------------------------------------------------------
            */

            const removePost =
                card.querySelector(
                    "[data-remove-post]"
                );

            if (removePost) {

                removePost.addEventListener(
                    "click",
                    function () {

                        const cards =
                            postsContainer.querySelectorAll(
                                ".post-card"
                            );

                        if (cards.length <= 1) {

                            showToast(
                                "error",
                                "Poste requis",
                                "Une campagne doit contenir au moins un poste."
                            );

                            return;
                        }


                        card.remove();

                        updatePostNumbers();

                        updateSummary();

                        reindexPosts();
                    }
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Compétence personnalisée
            |--------------------------------------------------------------------------
            */

            const toggleCustom =
                card.querySelector(
                    "[data-toggle-custom]"
                );

            const customBox =
                card.querySelector(
                    "[data-custom-box]"
                );

            const customList =
                card.querySelector(
                    "[data-custom-list]"
                );

            const addCustom =
                card.querySelector(
                    "[data-add-custom]"
                );


            if (
                toggleCustom &&
                customBox
            ) {

                toggleCustom.addEventListener(
                    "click",
                    function () {

                        customBox.hidden =
                            !customBox.hidden;

                        if (
                            !customBox.hidden &&
                            customList.children.length === 0
                        ) {

                            addCustomCompetence(
                                card
                            );
                        }
                    }
                );
            }


            if (addCustom) {

                addCustom.addEventListener(
                    "click",
                    function () {

                        addCustomCompetence(
                            card
                        );
                    }
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Documents
            |--------------------------------------------------------------------------
            */

            const addDocument =
                card.querySelector(
                    "[data-add-document]"
                );

            if (addDocument) {

                addDocument.addEventListener(
                    "click",
                    function () {

                        addDocumentRow(
                            card
                        );
                    }
                );
            }


            card.addEventListener(
                "click",
                function (event) {

                    const removeDocument =
                        event.target.closest(
                            "[data-remove-document]"
                        );

                    if (!removeDocument) {
                        return;
                    }

                    const documentRows =
                        card.querySelectorAll(
                            "[data-document-row]"
                        );

                    if (documentRows.length <= 1) {

                        showToast(
                            "error",
                            "Document requis",
                            "Supprimez ce document uniquement si vous souhaitez qu'aucun document ne soit requis."
                        );

                        removeDocument
                            .closest(
                                "[data-document-row]"
                            )
                            .remove();

                    } else {

                        removeDocument
                            .closest(
                                "[data-document-row]"
                            )
                            .remove();
                    }

                    reindexPosts();
                }
            );
        }


        function addCustomCompetence(card) {

            const customList =
                card.querySelector(
                    "[data-custom-list]"
                );

            if (!customList) {
                return;
            }

            const index =
                card.dataset.postIndex;

            const currentRows =
                customList.querySelectorAll(
                    ".custom-competence-row"
                );

            const customIndex =
                currentRows.length;


            const html = `
                <div class="custom-competence-row">

                    <input
                        type="text"
                        name="postes[${index}][custom_competences][]"
                        maxlength="100"
                        placeholder="Ex. Laravel"
                        class="custom-competence-input"
                    >

                    <button
                        type="button"
                        class="remove-custom"
                        data-remove-custom
                        aria-label="Supprimer"
                    >
                        ×
                    </button>

                </div>
            `;

            customList.insertAdjacentHTML(
                "beforeend",
                html
            );


            const input =
                customList.lastElementChild.querySelector(
                    "input"
                );

            if (input) {
                input.focus();
            }
        }


        function addDocumentRow(card) {

            const index =
                card.dataset.postIndex;

            const container =
                card.querySelector(
                    "[data-documents-container]"
                );

            if (!container) {
                return;
            }

            const rows =
                container.querySelectorAll(
                    "[data-document-row]"
                );

            const documentIndex =
                rows.length;


            const html =
                createDocumentRow(
                    index,
                    documentIndex,
                    documents,
                    "cv",
                    true
                );

            container.insertAdjacentHTML(
                "beforeend",
                html
            );

            reindexPosts();
        }


        /*
        |--------------------------------------------------------------------------
        | Suppression compétence personnalisée
        |--------------------------------------------------------------------------
        */

        postsContainer.addEventListener(
            "click",
            function (event) {

                const remove =
                    event.target.closest(
                        "[data-remove-custom]"
                    );

                if (!remove) {
                    return;
                }

                const row =
                    remove.closest(
                        ".custom-competence-row"
                    );

                if (row) {
                    row.remove();
                }
            }
        );


        /*
        |--------------------------------------------------------------------------
        | Numérotation
        |--------------------------------------------------------------------------
        */

        function updatePostNumbers() {

            const cards =
                postsContainer.querySelectorAll(
                    ".post-card"
                );

            cards.forEach(
                function (card, position) {

                    const number =
                        card.querySelector(
                            ".post-number"
                        );

                    if (number) {

                        number.textContent =
                            `POSTE ${position + 1}`;
                    }
                }
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Résumé nombre postes
        |--------------------------------------------------------------------------
        */

        function updateSummary() {

            if (!summaryPostCount) {
                return;
            }

            const count =
                postsContainer.querySelectorAll(
                    ".post-card"
                ).length;

            summaryPostCount.textContent =
                count === 1
                    ? "1 poste"
                    : `${count} postes`;
        }


        /*
        |--------------------------------------------------------------------------
        | Réindexation
        |--------------------------------------------------------------------------
        */

        function reindexPosts() {

            const cards =
                postsContainer.querySelectorAll(
                    ".post-card"
                );

            cards.forEach(
                function (card, newIndex) {

                    card.dataset.postIndex =
                        newIndex;


                    /*
                    | Inputs
                    */

                    card.querySelectorAll(
                        "[name]"
                    ).forEach(
                        function (element) {

                            const name =
                                element.getAttribute(
                                    "name"
                                );

                            if (!name) {
                                return;
                            }

                            const newName =
                                name.replace(
                                    /postes\[\d+\]/,
                                    `postes[${newIndex}]`
                                );

                            element.setAttribute(
                                "name",
                                newName
                            );
                        }
                    );


                    /*
                    | Documents
                    */

                    const documentRows =
                        card.querySelectorAll(
                            "[data-document-row]"
                        );

                    documentRows.forEach(
                        function (
                            row,
                            documentIndex
                        ) {

                            row.querySelectorAll(
                                "[name]"
                            ).forEach(
                                function (element) {

                                    const name =
                                        element.getAttribute(
                                            "name"
                                        );

                                    if (!name) {
                                        return;
                                    }

                                    const newName =
                                        name
                                            .replace(
                                                /postes\[\d+\]/,
                                                `postes[${newIndex}]`
                                            )
                                            .replace(
                                                /\[documents\]\[\d+\]/,
                                                `[documents][${documentIndex}]`
                                            );

                                    element.setAttribute(
                                        "name",
                                        newName
                                    );
                                }
                            );
                        }
                    );
                }
            );

            updatePostNumbers();

            updateSummary();
        }


        /*
        |--------------------------------------------------------------------------
        | Validation
        |--------------------------------------------------------------------------
        */

        function validateForm(form) {

            let valid = true;

            let firstElement = null;


            /*
            | Titre
            */

            const titre =
                document.getElementById(
                    "titre"
                );

            if (!titre.value.trim()) {

                setError(
                    titre,
                    "Le titre de la campagne est obligatoire."
                );

                valid = false;

                firstElement ||= titre;
            }


            /*
            | Description
            */

            const description =
                document.getElementById(
                    "description"
                );

            if (!description.value.trim()) {

                setError(
                    description,
                    "La description générale est obligatoire."
                );

                valid = false;

                firstElement ||= description;
            }


            /*
            | Lieu
            */

            const lieu =
                document.getElementById(
                    "lieu"
                );

            if (!lieu.value.trim()) {

                setError(
                    lieu,
                    "Le lieu est obligatoire."
                );

                valid = false;

                firstElement ||= lieu;
            }


            /*
            | Contrat
            */

            const contrat =
                document.getElementById(
                    "type_contrat"
                );

            if (!contrat.value) {

                setError(
                    contrat,
                    "Sélectionnez un type de contrat."
                );

                valid = false;

                firstElement ||= contrat;
            }


            /*
            | Date
            */

            const date =
                document.getElementById(
                    "date_limite"
                );

            if (!date.value) {

                setError(
                    date,
                    "La date limite est obligatoire."
                );

                valid = false;

                firstElement ||= date;

            } else {

                const selected =
                    new Date(
                        date.value + "T00:00:00"
                    );

                const today =
                    new Date();

                today.setHours(
                    0,
                    0,
                    0,
                    0
                );

                if (selected <= today) {

                    setError(
                        date,
                        "La date limite doit être ultérieure à aujourd'hui."
                    );

                    valid = false;

                    firstElement ||= date;
                }
            }


            /*
            | Postes
            */

            const cards =
                postsContainer.querySelectorAll(
                    ".post-card"
                );

            if (cards.length === 0) {

                showPostsError(
                    "Ajoutez au moins un poste."
                );

                valid = false;

            } else {

                cards.forEach(
                    function (card) {

                        const title =
                            card.querySelector(
                                ".post-title-input"
                            );

                        const number =
                            card.querySelector(
                                'input[name*="[nombre_de_candidats_voulus]"]'
                            );

                        const experience =
                            card.querySelector(
                                'select[name*="[niveau_experience]"]'
                            );

                        const competencies =
                            card.querySelectorAll(
                                'input[name*="[competences][]"]:checked'
                            );

                        const customCompetencies =
                            card.querySelectorAll(
                                'input[name*="[custom_competences][]"]'
                            );


                        /*
                        | Titre
                        */

                        if (
                            !title ||
                            !title.value.trim()
                        ) {

                            setPostError(
                                title,
                                "Le titre du poste est obligatoire."
                            );

                            valid = false;

                            firstElement ||=
                                title;
                        }


                        /*
                        | Nombre
                        */

                        if (
                            !number ||
                            !number.value ||
                            parseInt(
                                number.value,
                                10
                            ) < 1
                        ) {

                            setPostError(
                                number,
                                "Indiquez au moins 1 candidat."
                            );

                            valid = false;

                            firstElement ||=
                                number;
                        }


                        /*
                        | Expérience
                        */

                        if (
                            !experience ||
                            !experience.value
                        ) {

                            setPostError(
                                experience,
                                "Sélectionnez un niveau d'expérience."
                            );

                            valid = false;

                            firstElement ||=
                                experience;
                        }


                        /*
                        | Compétences
                        */

                        let hasCustom =
                            false;

                        customCompetencies.forEach(
                            function (input) {

                                if (
                                    input.value.trim()
                                ) {

                                    hasCustom =
                                        true;
                                }
                            }
                        );

                        if (
                            competencies.length === 0 &&
                            !hasCustom
                        ) {

                            const error =
                                card.querySelector(
                                    '[data-post-error="competences"]'
                                );

                            if (error) {

                                error.textContent =
                                    "Ajoutez au moins une compétence pour ce poste.";

                                error.classList.add(
                                    "visible"
                                );
                            }

                            valid = false;

                            firstElement ||=
                                card.querySelector(
                                    ".competence-option input"
                                );
                        }
                    }
                );
            }


            return {
                valid,
                firstElement
            };
        }


        /*
        |--------------------------------------------------------------------------
        | Soumission
        |--------------------------------------------------------------------------
        */

        async function submitForm(
            form,
            page
        ) {

            const submitButton =
                document.getElementById(
                    "publierOffreSubmit"
                );

            const submitText =
                submitButton.querySelector(
                    ".submit-text"
                );

            const submitLoading =
                submitButton.querySelector(
                    ".submit-loading"
                );


            submitButton.disabled =
                true;

            submitText.hidden =
                true;

            submitLoading.hidden =
                false;


            try {

                reindexPosts();

                const formData =
                    new FormData(form);

                const actionUrl =
                    page.dataset.actionUrl;


                const response =
                    await fetch(
                        actionUrl,
                        {
                            method: "POST",
                            body: formData,
                            credentials: "same-origin",
                            headers: {
                                "X-Requested-With":
                                    "XMLHttpRequest"
                            }
                        }
                    );


                const result =
                    await response.json();


                if (!response.ok || !result.success) {

                    handleServerErrors(
                        result
                    );

                    showToast(
                        "error",
                        "Publication impossible",
                        result.message ||
                            "Veuillez vérifier les informations."
                    );

                    return;
                }


                /*
                | Succès
                */

                showToast(
                    "success",
                    "Campagne publiée",
                    result.message ||
                        "Votre campagne a été publiée avec succès."
                );


                /*
                | Nouveau CSRF
                */

                if (
                    result.data &&
                    result.data.csrf_token
                ) {

                    const csrf =
                        form.querySelector(
                            'input[name="csrf_token"]'
                        );

                    if (csrf) {

                        csrf.value =
                            result.data.csrf_token;
                    }
                }


                /*
                | Reset
                */

                form.reset();

                postsContainer.innerHTML =
                    "";

                postIndex = 0;

                addPost();


                /*
                | Date min
                */

                if (dateInput) {

                    const tomorrow =
                        new Date();

                    tomorrow.setDate(
                        tomorrow.getDate() + 1
                    );

                    dateInput.min =
                        formatDate(
                            tomorrow
                        );
                }


                /*
                | Retour éventuel vers Mes Offres
                */

                setTimeout(
                    function () {

                        navigateTo(
                            "offres"
                        );

                    },
                    1800
                );


            } catch (error) {

                console.error(
                    "Erreur publication :",
                    error
                );

                showToast(
                    "error",
                    "Erreur technique",
                    "Impossible de contacter le serveur."
                );

            } finally {

                submitButton.disabled =
                    false;

                submitText.hidden =
                    false;

                submitLoading.hidden =
                    true;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Erreurs serveur
        |--------------------------------------------------------------------------
        */

        function handleServerErrors(
            result
        ) {

            if (
                !result ||
                !result.errors
            ) {
                return;
            }

            const errors =
                result.errors;


            Object.entries(
                errors
            ).forEach(
                function (
                    [key, message]
                ) {

                    if (
                        key === "postes"
                    ) {

                        showPostsError(
                            message
                        );

                        return;
                    }


                    if (
                        key.startsWith(
                            "postes."
                        )
                    ) {

                        const match =
                            key.match(
                                /^postes\.(\d+)\.(.+)$/
                            );

                        if (!match) {
                            return;
                        }

                        const index =
                            parseInt(
                                match[1],
                                10
                            );

                        const field =
                            match[2];

                        const card =
                            postsContainer.querySelector(
                                `.post-card[data-post-index="${index}"]`
                            );

                        if (!card) {
                            return;
                        }

                        const element =
                            card.querySelector(
                                `[name="postes[${index}][${field}]"]`
                            );

                        if (element) {

                            setPostError(
                                element,
                                message
                            );
                        }

                        return;
                    }


                    const element =
                        document.querySelector(
                            `[name="${key}"]`
                        );

                    if (element) {

                        setError(
                            element,
                            message
                        );
                    }
                }
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Erreurs
        |--------------------------------------------------------------------------
        */

        function clearAllErrors() {

            document
                .querySelectorAll(
                    ".field-error"
                )
                .forEach(
                    function (element) {

                        element.textContent =
                            "";

                        element.classList.remove(
                            "visible"
                        );
                    }
                );

            document
                .querySelectorAll(
                    ".is-invalid"
                )
                .forEach(
                    function (element) {

                        element.classList.remove(
                            "is-invalid"
                        );
                    }
                );

            const postsError =
                document.getElementById(
                    "postsError"
                );

            if (postsError) {

                postsError.hidden =
                    true;

                postsError.textContent =
                    "";
            }
        }


        function setError(
            element,
            message
        ) {

            if (!element) {
                return;
            }

            element.classList.add(
                "is-invalid"
            );

            const group =
                element.closest(
                    ".form-group"
                );

            if (!group) {
                return;
            }

            const error =
                group.querySelector(
                    ".field-error"
                );

            if (error) {

                error.textContent =
                    message;

                error.classList.add(
                    "visible"
                );
            }
        }


        function setPostError(
            element,
            message
        ) {

            if (!element) {
                return;
            }

            element.classList.add(
                "is-invalid"
            );

            const card =
                element.closest(
                    ".post-card"
                );

            if (!card) {
                return;
            }

            const error =
                card.querySelector(
                    `[data-post-error="${getPostField(element)}"]`
                );

            if (error) {

                error.textContent =
                    message;

                error.classList.add(
                    "visible"
                );

            } else {

                const generic =
                    card.querySelector(
                        ".post-competence-error"
                    );

                if (generic) {

                    generic.textContent =
                        message;

                    generic.classList.add(
                        "visible"
                    );
                }
            }
        }


        function getPostField(
            element
        ) {

            const name =
                element.getAttribute(
                    "name"
                ) || "";


            if (
                name.includes(
                    "[titre_poste]"
                )
            ) {
                return "titre_poste";
            }

            if (
                name.includes(
                    "[nombre_de_candidats_voulus]"
                )
            ) {
                return "nombre_de_candidats_voulus";
            }

            if (
                name.includes(
                    "[niveau_experience]"
                )
            ) {
                return "niveau_experience";
            }

            if (
                name.includes(
                    "[description]"
                )
            ) {
                return "description";
            }

            if (
                name.includes(
                    "[profil_recherche]"
                )
            ) {
                return "profil_recherche";
            }

            return "competences";
        }


        function showPostsError(
            message
        ) {

            const error =
                document.getElementById(
                    "postsError"
                );

            if (!error) {
                return;
            }

            error.textContent =
                message;

            error.hidden =
                false;
        }


        /*
        |--------------------------------------------------------------------------
        | Compteurs
        |--------------------------------------------------------------------------
        */

        function setupCounter(
            input,
            counter
        ) {

            if (!input || !counter) {
                return;
            }

            function update() {

                const max =
                    input.maxLength > 0
                        ? input.maxLength
                        : 0;

                counter.textContent =
                    max
                        ? `${input.value.length} / ${max}`
                        : `${input.value.length}`;

            }

            input.addEventListener(
                "input",
                update
            );

            update();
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

            const toast =
                document.getElementById(
                    "publierToast"
                );

            if (!toast) {
                return;
            }

            clearTimeout(
                toastTimer
            );

            toast.classList.remove(
                "toast-success",
                "toast-error"
            );

            toast.classList.add(
                type === "success"
                    ? "toast-success"
                    : "toast-error"
            );


            const icon =
                toast.querySelector(
                    ".publier-toast-icon"
                );

            const titleElement =
                toast.querySelector(
                    ".publier-toast-title"
                );

            const messageElement =
                toast.querySelector(
                    ".publier-toast-message"
                );


            if (icon) {

                icon.textContent =
                    type === "success"
                        ? "✓"
                        : "!";
            }

            if (titleElement) {

                titleElement.textContent =
                    title;
            }

            if (messageElement) {

                messageElement.textContent =
                    message;
            }

            toast.hidden =
                false;


            requestAnimationFrame(
                function () {

                    toast.classList.add(
                        "toast-visible"
                    );
                }
            );


            toastTimer =
                setTimeout(
                    hideToast,
                    6000
                );
        }


        function hideToast() {

            const toast =
                document.getElementById(
                    "publierToast"
                );

            if (!toast) {
                return;
            }

            toast.classList.remove(
                "toast-visible"
            );

            setTimeout(
                function () {

                    toast.hidden =
                        true;

                },
                250
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Navigation dashboard
        |--------------------------------------------------------------------------
        */

        function navigateTo(
            route
        ) {

            if (
                typeof window.loadPage ===
                "function"
            ) {

                window.loadPage(
                    route
                );

                return;
            }


            const target =
                document.querySelector(
                    `[data-page="${route}"]`
                );

            if (target) {

                target.click();

                return;
            }


            console.warn(
                "Navigation impossible vers :",
                route
            );
        }


        /*
        |--------------------------------------------------------------------------
        | Date
        |--------------------------------------------------------------------------
        */

        function formatDate(
            date
        ) {

            const year =
                date.getFullYear();

            const month =
                String(
                    date.getMonth() + 1
                ).padStart(
                    2,
                    "0"
                );

            const day =
                String(
                    date.getDate()
                ).padStart(
                    2,
                    "0"
                );

            return `${year}-${month}-${day}`;
        }


        /*
        |--------------------------------------------------------------------------
        | Escape HTML
        |--------------------------------------------------------------------------
        */

        function escapeHtml(
            value
        ) {

            return String(value)
                .replace(
                    /&/g,
                    "&amp;"
                )
                .replace(
                    /</g,
                    "&lt;"
                )
                .replace(
                    />/g,
                    "&gt;"
                )
                .replace(
                    /"/g,
                    "&quot;"
                )
                .replace(
                    /'/g,
                    "&#039;"
                );
        }

    }


    /*
    |--------------------------------------------------------------------------
    | Initialisation publique
    |--------------------------------------------------------------------------
    */

    window.initPublierOffrePage =
        initPublierOffrePage;


    /*
    |--------------------------------------------------------------------------
    | Initialisation immédiate
    |--------------------------------------------------------------------------
    */

    if (
        document.readyState ===
        "loading"
    ) {

        document.addEventListener(
            "DOMContentLoaded",
            initPublierOffrePage
        );

    } else {

        initPublierOffrePage();
    }

})();