document.addEventListener("DOMContentLoaded", () => {
    const feedContainer = document.getElementById("accueilFeed");
    const loader = document.getElementById("feedLoader");
    const endMessage = document.getElementById("feedEnd");

    let groupIndex = 0;
    let isLoading = false;
    let hasMore = true;

    async function loadNextGroup() {
        if (isLoading || !hasMore) return;

        isLoading = true;
        loader.style.display = "block";

        const offresOffset = groupIndex * 10;
        const publicationsOffset = groupIndex * 10;
        const connexionsOffset = groupIndex * 30;

        try {
            const [offresRes, publicationsRes, connexionsRes] = await Promise.all([
                fetch(`${BASE_URL}api/candidat/get_accueil_offres.php?offset=${offresOffset}&limit=10`, {
                    credentials: "include"
                }),
                fetch(`${BASE_URL}api/candidat/get_accueil_publications.php?offset=${publicationsOffset}&limit=10`, {
                    credentials: "include"
                }),
                fetch(`${BASE_URL}api/candidat/get_accueil_connexions.php?offset=${connexionsOffset}&limit=30`, {
                    credentials: "include"
                })
            ]);

            const offresData = await offresRes.json();
            const publicationsData = await publicationsRes.json();
            const connexionsData = await connexionsRes.json();

            const offres = offresData.success ? (offresData.data || []) : [];
            const publications = publicationsData.success ? (publicationsData.data || []) : [];
            const connexions = connexionsData.success ? (connexionsData.data || []) : [];

            if (offres.length === 0 && publications.length === 0 && connexions.length === 0) {
                hasMore = false;
                loader.style.display = "none";
                endMessage.style.display = "block";
                return;
            }

            const groupElement = createFeedGroup({
                groupNumber: groupIndex + 1,
                offres,
                publications,
                connexions
            });

            feedContainer.appendChild(groupElement);
            groupIndex++;

            const noMoreOffres = offres.length < 10;
            const noMorePublications = publications.length < 10;
            const noMoreConnexions = connexions.length < 30;

            if (noMoreOffres && noMorePublications && noMoreConnexions) {
                hasMore = false;
                endMessage.style.display = "block";
            }

        } catch (error) {
            console.error("Erreur chargement accueil :", error);
        } finally {
            isLoading = false;
            loader.style.display = hasMore ? "block" : "none";
        }
    }

    function createFeedGroup({ groupNumber, offres, publications, connexions }) {
        const group = document.createElement("div");
        group.className = "feed-group";

        const state = {
            offreIndex: 0,
            publicationIndex: 0,
            connexionIndex: 0
        };

        const offresBlock = createOffresBlock(groupNumber, offres, state);
        const publicationsBlock = createPublicationsBlock(groupNumber, publications, state);
        const connexionsBlock = createConnexionsBlock(groupNumber, connexions, state);

        if (offres.length > 0) group.appendChild(offresBlock);
        if (publications.length > 0) group.appendChild(publicationsBlock);
        if (connexions.length > 0) group.appendChild(connexionsBlock);

        return group;
    }

    function createOffresBlock(groupNumber, offres, state) {
        const block = document.createElement("section");
        block.className = "feed-block";

        const contentId = `offres-content-${groupNumber}`;
        const counterId = `offres-counter-${groupNumber}`;

        block.innerHTML = `
            <div class="feed-block__header">
                <div class="feed-block__title-wrap">
                    <h2>Offres recommandées</h2>
                    <p>Groupe ${groupNumber} • 1 offre visible à la fois</p>
                </div>

                <div class="feed-nav">
                    <span class="feed-counter" id="${counterId}">1 / ${offres.length}</span>
                    <button class="feed-next-btn" type="button">></button>
                </div>
            </div>

            <div id="${contentId}"></div>
        `;

        const content = block.querySelector(`#${contentId}`);
        const counter = block.querySelector(`#${counterId}`);
        const btn = block.querySelector(".feed-next-btn");

        const render = () => {
            if (!offres.length) {
                content.innerHTML = `<p>Aucune offre disponible.</p>`;
                btn.disabled = true;
                return;
            }

            const offre = offres[state.offreIndex];
            content.innerHTML = renderOffreCard(offre);
            counter.textContent = `${state.offreIndex + 1} / ${offres.length}`;
            btn.disabled = offres.length <= 1;
        };

        btn.addEventListener("click", () => {
            if (!offres.length) return;
            state.offreIndex = (state.offreIndex + 1) % offres.length;
            render();
        });

        render();
        return block;
    }

    function createPublicationsBlock(groupNumber, publications, state) {
        const block = document.createElement("section");
        block.className = "feed-block";

        const contentId = `publications-content-${groupNumber}`;
        const counterId = `publications-counter-${groupNumber}`;

        block.innerHTML = `
            <div class="feed-block__header">
                <div class="feed-block__title-wrap">
                    <h2>Publications récentes</h2>
                    <p>Groupe ${groupNumber} • 1 publication visible à la fois</p>
                </div>

                <div class="feed-nav">
                    <span class="feed-counter" id="${counterId}">1 / ${publications.length}</span>
                    <button class="feed-next-btn" type="button">></button>
                </div>
            </div>

            <div id="${contentId}"></div>
        `;

        const content = block.querySelector(`#${contentId}`);
        const counter = block.querySelector(`#${counterId}`);
        const btn = block.querySelector(".feed-next-btn");

        const render = () => {
            if (!publications.length) {
                content.innerHTML = `<p>Aucune publication disponible.</p>`;
                btn.disabled = true;
                return;
            }

            const publication = publications[state.publicationIndex];
            content.innerHTML = renderPublicationCard(publication);
            counter.textContent = `${state.publicationIndex + 1} / ${publications.length}`;
            btn.disabled = publications.length <= 1;
        };

        btn.addEventListener("click", () => {
            if (!publications.length) return;
            state.publicationIndex = (state.publicationIndex + 1) % publications.length;
            render();
        });

        render();
        return block;
    }

    function createConnexionsBlock(groupNumber, connexions, state) {
        const block = document.createElement("section");
        block.className = "feed-block";

        const contentId = `connexions-content-${groupNumber}`;
        const counterId = `connexions-counter-${groupNumber}`;

        block.innerHTML = `
            <div class="feed-block__header">
                <div class="feed-block__title-wrap">
                    <h2>Connexions suggérées</h2>
                    <p>Groupe ${groupNumber} • 3 profils visibles à la fois</p>
                </div>

                <div class="feed-nav">
                    <span class="feed-counter" id="${counterId}">1 - ${Math.min(3, connexions.length)} / ${connexions.length}</span>
                    <button class="feed-next-btn" type="button">></button>
                </div>
            </div>

            <div id="${contentId}"></div>
        `;

        const content = block.querySelector(`#${contentId}`);
        const counter = block.querySelector(`#${counterId}`);
        const btn = block.querySelector(".feed-next-btn");

        const render = () => {
            if (!connexions.length) {
                content.innerHTML = `<p>Aucune suggestion de connexion disponible.</p>`;
                btn.disabled = true;
                return;
            }

            const visible = connexions.slice(state.connexionIndex, state.connexionIndex + 3);

            content.innerHTML = `
                <div class="connexions-grid">
                    ${visible.map(renderConnexionCard).join("")}
                </div>
            `;

            const start = state.connexionIndex + 1;
            const end = Math.min(state.connexionIndex + 3, connexions.length);
            counter.textContent = `${start} - ${end} / ${connexions.length}`;
            btn.disabled = connexions.length <= 3;
        };

        btn.addEventListener("click", () => {
            if (!connexions.length) return;

            let nextIndex = state.connexionIndex + 3;
            if (nextIndex >= connexions.length) {
                nextIndex = 0;
            }

            state.connexionIndex = nextIndex;
            render();
        });

        render();
        return block;
    }

    function renderOffreCard(offre) {
        const salaireMin = offre.salaire_min ? Number(offre.salaire_min).toLocaleString("fr-FR") : "—";
        const salaireMax = offre.salaire_max ? Number(offre.salaire_max).toLocaleString("fr-FR") : "—";
        const salaire = (offre.salaire_min || offre.salaire_max)
            ? `${salaireMin} - ${salaireMax} ${offre.devise || ""}`.trim()
            : "Non précisé";

        return `
            <div class="offre-card">
                <div class="offre-top">
                    <div class="offre-main">
                        <span class="offre-badge">${escapeHtml(offre.type_contrat || "Contrat")}</span>
                        <h3 class="offre-title">${escapeHtml(offre.titre || "Sans titre")}</h3>

                        <div class="offre-meta">
                            <span class="meta-pill">${escapeHtml(offre.entreprise_nom || "Entreprise")}</span>
                            <span class="meta-pill">${escapeHtml(offre.lieu || "Lieu non précisé")}</span>
                            <span class="meta-pill">${escapeHtml(offre.niveau_experience || "Expérience")}</span>
                            <span class="meta-pill">${offre.teletravail == 1 ? "Télétravail" : "Présentiel / Mixte"}</span>
                        </div>

                        <p class="offre-desc">${escapeHtml(limitText(offre.description || "", 280))}</p>
                    </div>

                    <div class="offre-salary">
                        <strong>${salaire}</strong>
                        <span>Salaire estimatif</span>
                    </div>
                </div>

                <div class="offre-footer">
                    <small>
                        Publiée le ${escapeHtml(offre.date_publication_fr || "")}
                        ${offre.date_limite_fr ? `• Limite : ${escapeHtml(offre.date_limite_fr)}` : ""}
                    </small>

                    <div class="offre-actions">
                        <button class="primary-btn" type="button">Voir l'offre</button>
                        <button class="secondary-btn" type="button">Sauvegarder</button>
                    </div>
                </div>
            </div>
        `;
    }

    function renderPublicationCard(publication) {
        const initials = getInitials(publication.prenom, publication.nom);

        return `
            <div class="publication-card">
                <div class="publication-author">
                    <div class="publication-avatar">${escapeHtml(initials)}</div>
                    <div>
                        <h4>${escapeHtml((publication.prenom || "") + " " + (publication.nom || ""))}</h4>
                        <p>
                            ${escapeHtml(publication.type_utilisateur || "Utilisateur")}
                            • ${escapeHtml(publication.created_at_fr || "")}
                        </p>
                    </div>
                </div>

                <p class="publication-content">${escapeHtml(publication.contenu || "Publication sans contenu.")}</p>

                <div class="publication-footer">
                    <div class="publication-tags">
                        <span class="publication-tag">${escapeHtml(publication.type_publication || "texte")}</span>
                        <span class="publication-tag">${escapeHtml(publication.visibilite || "public")}</span>
                    </div>

                    <div class="offre-actions">
                        <button class="primary-btn" type="button">Voir</button>
                        <button class="secondary-btn" type="button">Réagir</button>
                    </div>
                </div>
            </div>
        `;
    }

    function renderConnexionCard(connexion) {
        const initials = getInitials(connexion.prenom, connexion.nom);

        return `
            <div class="connexion-card">
                <div class="connexion-avatar">${escapeHtml(initials)}</div>

                <div>
                    <h4>${escapeHtml((connexion.prenom || "") + " " + (connexion.nom || ""))}</h4>
                    <p>${escapeHtml(connexion.type_utilisateur || "Utilisateur")}</p>
                    <p>${escapeHtml(connexion.email || "")}</p>
                </div>

                <button type="button">Se connecter</button>
            </div>
        `;
    }

    function getInitials(prenom = "", nom = "") {
        const p = prenom ? prenom.trim().charAt(0).toUpperCase() : "";
        const n = nom ? nom.trim().charAt(0).toUpperCase() : "";
        return (p + n) || "U";
    }

    function limitText(text, max) {
        if (!text) return "";
        return text.length > max ? text.substring(0, max) + "..." : text;
    }

    function escapeHtml(str) {
        return String(str ?? "")
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;")
            .replace(/'/g, "&#039;");
    }

    window.addEventListener("scroll", () => {
        if (!hasMore || isLoading) return;

        const scrollTop = window.scrollY;
        const viewport = window.innerHeight;
        const fullHeight = document.documentElement.scrollHeight;

        if (scrollTop + viewport >= fullHeight - 300) {
            loadNextGroup();
        }
    });

    loadNextGroup();
});