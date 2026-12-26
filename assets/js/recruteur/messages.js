(function () {
    "use strict";

    /* ================================================================
       ÉTAT GLOBAL DU MODULE
       ================================================================ */

    const MESSAGES_URL = (window.BASE_URL || "/") + "pages/recruteur/views/messages.php";

    let popoverOpenState = false;
    let widgetEl = null;
    let pollingInterval = null;
    let currentConversationId = null;
    let replyToMessage = null;

    /* ================================================================
       UTILITAIRES
       ================================================================ */

    function escapeHtml(value) {
        if (value === null || value === undefined) return "";
        return String(value)
            .replace(/&/g, "&amp;")
            .replace(/</g, "&lt;")
            .replace(/>/g, "&gt;")
            .replace(/"/g, "&quot;");
    }

    /**
     * Transforme les URLs présentes dans un texte déjà échappé (escapeHtml)
     * en liens cliquables.
     */
    function linkifyText(escapedText) {
        const urlRegex = /((https?:\/\/|www\.)[^\s<]+)/gi;
        return escapedText.replace(urlRegex, function (match) {
            let url = match;
            let trailing = "";

            const trailingMatch = url.match(/[).,!?;:'"]+$/);
            if (trailingMatch) {
                trailing = trailingMatch[0];
                url = url.slice(0, url.length - trailing.length);
            }

            const href = /^https?:\/\//i.test(url) ? url : "https://" + url;

            return `<a href="${href}" target="_blank" rel="noopener noreferrer" class="msg-link">${url}</a>${trailing}`;
        });
    }

    function postAction(payload, isFormData = false) {
        const options = {
            method: "POST",
            headers: { "X-Requested-With": "XMLHttpRequest" },
        };

        if (isFormData) {
            options.body = payload;
        } else {
            const formData = new FormData();
            Object.keys(payload).forEach((key) => formData.append(key, payload[key]));
            options.body = formData;
        }

        return fetch(MESSAGES_URL, options).then((r) => r.json());
    }

    function debounce(fn, delay) {
        let timer = null;
        return function (...args) {
            clearTimeout(timer);
            timer = setTimeout(() => fn.apply(this, args), delay);
        };
    }

    /**
     * Récupère l'ID de l'utilisateur connecté depuis le DOM.
     */
     function getMonId() {
        /* 1. Variable globale (le plus fiable) */
        if (typeof window.USER_ID !== "undefined" && window.USER_ID > 0) {
            return parseInt(window.USER_ID, 10);
        }

        /* 2. Cherche un élément avec data-me */
        const meEl = document.getElementById("messagesFullView") ||
                     document.querySelector("[data-me]");
        if (meEl && meEl.dataset.me) {
            return parseInt(meEl.dataset.me, 10);
        }

        /* 3. Fallback : essaie de lire depuis le body */
        if (document.body.dataset.me) {
            return parseInt(document.body.dataset.me, 10);
        }

        console.warn("[messages] Impossible de détecter monId.");
        return 0;
    }
    /* ================================================================
       TOASTS ET CONFIRMATION — Remplacement de alert()/confirm()/prompt()
       ================================================================ */

    function msgToast(type, title, message) {
        let container = document.getElementById("msgToastContainer");

        if (!container) {
            container = document.createElement("div");
            container.id = "msgToastContainer";
            container.className = "msg-toast-container";
            document.body.appendChild(container);
        }

        const icons = {
            success: "fa-circle-check",
            error: "fa-circle-exclamation",
            info: "fa-circle-info",
            warning: "fa-triangle-exclamation",
        };

        const toast = document.createElement("div");
        toast.className = `msg-toast msg-toast--${type}`;
        toast.innerHTML = `
            <i class="fa-solid ${icons[type] || icons.info}"></i>
            <div class="msg-toast__body">
                <strong>${escapeHtml(title || "")}</strong>
                <span>${escapeHtml(message || "")}</span>
            </div>
            <button type="button" class="msg-toast__close" aria-label="Fermer">
                <i class="fa-solid fa-xmark"></i>
            </button>
        `;

        container.appendChild(toast);

        requestAnimationFrame(() => toast.classList.add("is-open"));

        const closeBtn = toast.querySelector(".msg-toast__close");
        const closeToast = () => {
            toast.classList.remove("is-open");
            setTimeout(() => toast.remove(), 250);
        };

        closeBtn.addEventListener("click", closeToast);
        setTimeout(closeToast, 4000);
    }

    function msgConfirm(options) {
        const opts = options || {};

        const existing = document.getElementById("msgConfirmModal");
        if (existing) existing.remove();

        const modal = document.createElement("div");
        modal.id = "msgConfirmModal";
        modal.className = "msg-confirm-modal";

        const isInput = !!opts.input;

        modal.innerHTML = `
            <div class="msg-confirm-backdrop" data-close></div>
            <div class="msg-confirm-content" role="dialog" aria-modal="true">
                <div class="msg-confirm-icon ${opts.danger ? "msg-confirm-icon--danger" : ""}">
                    <i class="fa-solid ${opts.danger ? "fa-triangle-exclamation" : "fa-circle-question"}"></i>
                </div>
                <h3>${escapeHtml(opts.title || "Confirmation")}</h3>
                <p>${escapeHtml(opts.message || "Êtes-vous sûr ?")}</p>
                ${isInput ? `
                    <input type="text"
                           class="msg-confirm-input"
                           placeholder="${escapeHtml(opts.inputPlaceholder || "")}"
                           value="${escapeHtml(opts.inputValue || "")}"
                           maxlength="2000">
                ` : ""}
                <div class="msg-confirm-actions">
                    <button type="button" class="msg-confirm-btn msg-confirm-btn--light" data-close>
                        ${escapeHtml(opts.cancelText || "Annuler")}
                    </button>
                    <button type="button" class="msg-confirm-btn ${opts.danger ? "msg-confirm-btn--danger" : "msg-confirm-btn--primary"}" data-confirm>
                        ${escapeHtml(opts.okText || "Confirmer")}
                    </button>
                </div>
            </div>
        `;

        document.body.appendChild(modal);
        requestAnimationFrame(() => modal.classList.add("is-open"));

        const close = () => {
            modal.classList.remove("is-open");
            setTimeout(() => modal.remove(), 200);
        };

        modal.querySelectorAll("[data-close]").forEach((el) => {
            el.addEventListener("click", () => {
                close();
                if (typeof opts.onCancel === "function") opts.onCancel();
            });
        });

        const confirmBtn = modal.querySelector("[data-confirm]");
        const inputEl = modal.querySelector(".msg-confirm-input");

        if (isInput && inputEl) {
            setTimeout(() => {
                inputEl.focus();
                inputEl.setSelectionRange(inputEl.value.length, inputEl.value.length);
            }, 100);

            inputEl.addEventListener("keydown", (e) => {
                if (e.key === "Enter") {
                    e.preventDefault();
                    confirmBtn.click();
                }
            });
        }

        confirmBtn.addEventListener("click", () => {
            const val = isInput && inputEl ? inputEl.value.trim() : null;

            if (isInput && (val === null || val === "")) {
                msgToast("warning", "Champ vide", "Veuillez saisir une valeur.");
                return;
            }

            close();

            if (isInput && typeof opts.onInputConfirm === "function") {
                opts.onInputConfirm(val);
            } else if (typeof opts.onConfirm === "function") {
                opts.onConfirm();
            }
        });

        document.addEventListener("keydown", function escClose(e) {
            if (e.key === "Escape") {
                close();
                document.removeEventListener("keydown", escClose);
            }
        });
    }

    /* ================================================================
       DÉCLENCHEURS "MESSAGES"
       ================================================================ */

    function getHeaderIconButton() {
        return document.querySelector('.header-link[data-route="messages"]');
    }

    function closeParentDropdown(el) {
        const dropdown = el.closest(".dropdown-menu");
        if (!dropdown) return;
        dropdown.classList.remove("show");
        const toggle = dropdown.previousElementSibling;
        if (toggle && toggle.hasAttribute("aria-expanded")) {
            toggle.setAttribute("aria-expanded", "false");
        }
    }

    function initMessageTriggers() {
        document.querySelectorAll('[data-route="messages"]').forEach((el) => {
            if (el.dataset.msgBound === "1") return;
            el.dataset.msgBound = "1";

            el.addEventListener("click", function (e) {
                e.stopPropagation();

                if (el.classList.contains("header-link")) {
                    togglePopover(el);
                } else {
                    closeParentDropdown(el);
                    closePopover();
                    openChatWidget(null);
                }
            });
        });
    }

    /* ================================================================
       POPOVER
       ================================================================ */

    function togglePopover(anchorBtn) {
        const existing = document.getElementById("messagesPopover");
        if (existing) {
            closePopover();
            return;
        }
        openPopover(anchorBtn);
    }

    function openPopover(anchorBtn) {
        const rect = anchorBtn.getBoundingClientRect();

        const popover = document.createElement("div");
        popover.id = "messagesPopover";
        popover.className = "msg-popover";
        popover.style.top = (rect.bottom + 10) + "px";
        popover.style.right = (window.innerWidth - rect.right) + "px";

        popover.innerHTML = `
            <div class="msg-popover__header">
                <h3>Messages</h3>
                <div class="msg-popover__search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="text" placeholder="Rechercher..." id="popoverSearchInput">
                </div>
            </div>
            <div class="msg-popover__list" id="popoverList">
                <div class="msg-loading"><div class="msg-spinner"></div></div>
            </div>
            <div class="msg-popover__footer">
                <button type="button" class="msg-link-btn" id="popoverNewMessage">
                    <i class="fa-solid fa-pen-to-square"></i> Nouveau message
                </button>
                <button type="button" class="msg-link-btn" id="popoverSeeAll">
                    Voir toutes les conversations
                </button>
            </div>
        `;

        document.body.appendChild(popover);
        requestAnimationFrame(() => popover.classList.add("is-open"));

        popoverOpenState = true;

        loadConversationsIntoList(document.getElementById("popoverList"), { fromPopover: true });
        startPopoverPolling(() => loadConversationsIntoList(document.getElementById("popoverList"), { fromPopover: true }));

        document.getElementById("popoverSeeAll").addEventListener("click", function () {
            closePopover();
            openChatWidget(null);
        });

        document.getElementById("popoverNewMessage").addEventListener("click", function () {
            closePopover();
            openChatWidget(null, { startNew: true });
        });

        const searchInput = document.getElementById("popoverSearchInput");
        searchInput.addEventListener("input", debounce(function () {
            const q = this.value.trim();
            if (q.length === 0) {
                loadConversationsIntoList(document.getElementById("popoverList"), { fromPopover: true });
                return;
            }
            searchAndRender(q, document.getElementById("popoverList"), { fromPopover: true });
        }, 300));

        setTimeout(() => {
            document.addEventListener("click", outsideClickPopover);
        }, 0);
        document.addEventListener("keydown", escKeyPopover);
    }

    function outsideClickPopover(e) {
        const popover = document.getElementById("messagesPopover");
        const btn = getHeaderIconButton();
        if (!popover) return;
        if (popover.contains(e.target) || (btn && btn.contains(e.target))) return;
        closePopover();
    }

    function escKeyPopover(e) {
        if (e.key === "Escape") closePopover();
    }

    function closePopover() {
        const popover = document.getElementById("messagesPopover");
        if (!popover) return;
        popover.classList.remove("is-open");
        stopPopoverPolling();
        setTimeout(() => popover.remove(), 180);
        popoverOpenState = false;
        document.removeEventListener("click", outsideClickPopover);
        document.removeEventListener("keydown", escKeyPopover);
    }

    let popoverPollingInterval = null;
    function startPopoverPolling(cb) {
        stopPopoverPolling();
        popoverPollingInterval = setInterval(cb, 4000);
    }
    function stopPopoverPolling() {
        if (popoverPollingInterval) {
            clearInterval(popoverPollingInterval);
            popoverPollingInterval = null;
        }
    }

    /* ================================================================
       RECHERCHE
       ================================================================ */

    function searchAndRender(query, listEl, ctx) {
        listEl.innerHTML = `<div class="msg-loading"><div class="msg-spinner"></div></div>`;

        postAction({ action: "search", q: query }).then((res) => {
            if (!res.success || res.resultats.length === 0) {
                listEl.innerHTML = `<p class="msg-empty">Aucun résultat.</p>`;
                return;
            }

            listEl.innerHTML = res.resultats.map((r) => `
                <div class="msg-conv-item" data-type="${r.type}" data-id="${r.id}">
                    <img src="${escapeHtml(r.photo)}" class="msg-conv-avatar" alt="">
                    <div class="msg-conv-info">
                        <div class="msg-conv-name">${escapeHtml(r.nom)}</div>
                        <div class="msg-conv-preview">${escapeHtml(r.sous_titre)}</div>
                    </div>
                </div>
            `).join("");

            listEl.querySelectorAll(".msg-conv-item").forEach((item) => {
                item.addEventListener("click", function () {
                    const type = this.dataset.type;
                    const id = parseInt(this.dataset.id, 10);

                    if (ctx && ctx.fromPopover) closePopover();

                    if (type === "user") {
                        postAction({ action: "start_conversation", id_utilisateur: id }).then((res2) => {
                            if (res2.success) {
                                openChatWidget(res2.id_conversation);
                            } else {
                                msgToast("error", "Impossible", res2.message || "Impossible de démarrer la conversation.");
                            }
                        });
                    } else {
                        openChatWidget(id);
                    }
                });
            });
        });
    }

    /* ================================================================
       CHARGEMENT DE LA LISTE DE CONVERSATIONS
       ================================================================ */

    function loadConversationsIntoList(listEl, ctx = {}) {
        if (!listEl) return;

        postAction({ action: "get_conversations" }).then((res) => {
            if (!res.success) return;

            updateHeaderBadge(res.conversations);

            if (res.conversations.length === 0) {
                listEl.innerHTML = `<p class="msg-empty">Aucune conversation pour le moment.</p>`;
                return;
            }

            listEl.innerHTML = res.conversations.map((c) => `
                <div class="msg-conv-item ${c.non_lus > 0 ? 'unread' : ''}" data-id="${c.id_conversation}">
                    <div class="msg-conv-avatar-wrap">
                        <img src="${escapeHtml(c.photo)}" class="msg-conv-avatar" alt="">
                    </div>
                    <div class="msg-conv-info">
                        <div class="msg-conv-top">
                            <span class="msg-conv-name">${escapeHtml(c.nom)}</span>
                            <span class="msg-conv-time">${escapeHtml(c.heure)}</span>
                        </div>
                        <div class="msg-conv-bottom">
                            <span class="msg-conv-preview">${escapeHtml(c.dernier_message)}</span>
                            ${c.non_lus > 0 ? `<span class="msg-badge">${c.non_lus}</span>` : ''}
                        </div>
                    </div>
                </div>
            `).join("");

            listEl.querySelectorAll(".msg-conv-item").forEach((item) => {
                item.addEventListener("click", function () {
                    const id = parseInt(this.dataset.id, 10);
                    if (ctx.fromPopover) {
                        closePopover();
                        openChatWidget(id);
                    } else {
                        openConversationInWidget(id);
                        if (widgetEl) widgetEl.classList.add("msg-widget--show-chat");
                    }
                });
            });
        });
    }

    function updateHeaderBadge(conversations) {
        const total = conversations.reduce((sum, c) => sum + (c.non_lus || 0), 0);
        const btn = getHeaderIconButton();
        if (btn) {
            let dot = btn.querySelector(".header-link__badge");
            if (total > 0) {
                if (!dot) {
                    dot = document.createElement("span");
                    dot.className = "header-link__badge";
                    btn.appendChild(dot);
                }
                dot.textContent = total > 9 ? "9+" : String(total);
            } else if (dot) {
                dot.remove();
            }
        }

        const widgetBadge = document.getElementById("msgWidgetBadge");
        if (widgetBadge) {
            if (total > 0) {
                widgetBadge.style.display = "inline-block";
                widgetBadge.textContent = total > 9 ? "9+" : String(total);
            } else {
                widgetBadge.style.display = "none";
            }
        }
    }

    /* ================================================================
       POLLING
       ================================================================ */

    function startWidgetPolling() {
        stopWidgetPolling();
        pollingInterval = setInterval(() => {
            if (widgetEl) {
                loadConversationsIntoList(widgetEl.querySelector(".msg-widget__list-body"), { fromPopover: false });
            }
            if (currentConversationId) {
                refreshCurrentConversation();
            }
        }, 4000);
    }

    function stopWidgetPolling() {
        if (pollingInterval) {
            clearInterval(pollingInterval);
            pollingInterval = null;
        }
    }

    /* ================================================================
       WIDGET FLOTTANT
       ================================================================ */

    function buildWidgetHtml() {
        return `
            <div class="msg-widget__header" id="msgWidgetHeader">
                <div class="msg-widget__header-title">
                    <i class="fa-solid fa-comment-dots"></i>
                    <span>Messagerie en direct</span>
                    <span class="msg-widget__badge" id="msgWidgetBadge" style="display:none;">0</span>
                </div>
                <div class="msg-widget__header-actions">
                    <button type="button" class="msg-widget__icon-btn" id="msgWidgetToggleBtn" title="Réduire">
                        <i class="fa-solid fa-chevron-down"></i>
                    </button>
                    <button type="button" class="msg-widget__icon-btn" id="msgWidgetCloseBtn" title="Fermer">
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
            </div>
            <div class="msg-widget__body">
                <div class="msg-widget__col msg-widget__col--list">
                                 <div class="msg-widget__list-header">
                        <div class="msg-widget__list-header-top">
                            <h2>Conversations</h2>
                            <button type="button" class="msg-group-create-btn" title="Nouveau groupe">
                                <i class="fa-solid fa-plus"></i>
                                <span>Nouveau</span>
                            </button>
                        </div>
                        <div class="msg-popover__search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" placeholder="Rechercher..." class="msg-widget-search-input">
                        </div>

                        <!-- 🆕 Conteneur du popover "Nouveau groupe" -->
                        <div class="msg-popover-anchor" id="msgCreateGroupPopover" hidden></div>
                    </div>
                    <div class="msg-widget__list-body"></div>
                </div>
                <div class="msg-widget__col msg-widget__col--chat">
                    <div class="msg-empty-chat">
                        <i class="fa-solid fa-comments"></i>
                        <p>Sélectionnez une conversation pour commencer.</p>
                    </div>
                </div>
            </div>
        `;
    }

    function ensureWidget() {
        if (widgetEl) return widgetEl;

        widgetEl = document.createElement("div");
        widgetEl.id = "chatWidget";
        widgetEl.className = "msg-widget is-minimized";
        widgetEl.innerHTML = buildWidgetHtml();
        document.body.appendChild(widgetEl);

        wireWidgetChrome(widgetEl);
        wireWidgetSearch(widgetEl);
        wireGroupCreateButton(widgetEl);

        return widgetEl;
    }

    function wireWidgetChrome(widget) {
        const header = widget.querySelector("#msgWidgetHeader");
        const toggleBtn = widget.querySelector("#msgWidgetToggleBtn");
        const closeBtn = widget.querySelector("#msgWidgetCloseBtn");

        function updateToggleIcon() {
            const icon = toggleBtn.querySelector("i");
            const isMin = widget.classList.contains("is-minimized");
            icon.className = isMin ? "fa-solid fa-chevron-up" : "fa-solid fa-chevron-down";
            toggleBtn.title = isMin ? "Agrandir" : "Réduire";
        }

        header.addEventListener("click", function (e) {
            if (e.target.closest("#msgWidgetCloseBtn")) return;
            widget.classList.toggle("is-minimized");
            updateToggleIcon();
        });

        closeBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            closeChatWidget();
        });

        widget._updateToggleIcon = updateToggleIcon;
        updateToggleIcon();
    }

    function wireWidgetSearch(widget) {
        const searchInput = widget.querySelector(".msg-widget-search-input");
        searchInput.addEventListener("input", debounce(function () {
            const q = this.value.trim();
            const listBody = widget.querySelector(".msg-widget__list-body");
            if (q.length === 0) {
                loadConversationsIntoList(listBody, { fromPopover: false });
                return;
            }
            searchAndRender(q, listBody, { fromPopover: false });
        }, 300));
    }

    function openChatWidget(idConversation, opts = {}) {
        const widget = ensureWidget();

        widget.classList.add("is-open");
        widget.classList.remove("is-minimized");
        if (widget._updateToggleIcon) widget._updateToggleIcon();

        loadConversationsIntoList(widget.querySelector(".msg-widget__list-body"), { fromPopover: false });
        startWidgetPolling();

        if (idConversation) {
            openConversationInWidget(idConversation);
            widget.classList.add("msg-widget--show-chat");
        } else {
            widget.classList.remove("msg-widget--show-chat");
            if (opts.startNew) {
                const searchInput = widget.querySelector(".msg-widget-search-input");
                if (searchInput) searchInput.focus();
            }
        }
    }

    function closeChatWidget() {
        if (!widgetEl) return;
        widgetEl.classList.remove("is-open");
        widgetEl.classList.add("is-minimized");
        if (widgetEl._updateToggleIcon) widgetEl._updateToggleIcon();
        stopWidgetPolling();
        currentConversationId = null;
    }

    /* ================================================================
       OUVRIR UNE CONVERSATION
       ================================================================ */

    function openConversationInWidget(idConversation) {
        if (!widgetEl) return;
        currentConversationId = idConversation;

        const chatCol = widgetEl.querySelector(".msg-widget__col--chat");
        chatCol.innerHTML = `<div class="msg-loading"><div class="msg-spinner"></div></div>`;

        postAction({ action: "get_conversation", id_conversation: idConversation }).then((res) => {
            if (!res.success) {
                chatCol.innerHTML = `<p class="msg-empty">${escapeHtml(res.message || 'Erreur.')}</p>`;
                return;
            }

            renderChat(chatCol, res);

            widgetEl.querySelectorAll(".msg-conv-item").forEach((item) => {
                item.classList.toggle("active", parseInt(item.dataset.id, 10) === idConversation);
            });
        });
    }

    function refreshCurrentConversation() {
        if (!currentConversationId || !widgetEl) return;

        postAction({ action: "get_conversation", id_conversation: currentConversationId }).then((res) => {
            if (!res.success) return;
            const chatCol = widgetEl.querySelector(".msg-widget__col--chat");
            const messagesBody = chatCol.querySelector(".msg-messages-body");
            if (!messagesBody) return;

            const wasNearBottom =
                messagesBody.scrollHeight - messagesBody.scrollTop - messagesBody.clientHeight < 80;

            renderMessagesOnly(messagesBody, res.messages);

            if (wasNearBottom) {
                messagesBody.scrollTop = messagesBody.scrollHeight;
            }
        });
    }

    /* ================================================================
       RENDU DU CHAT
       ================================================================ */
    function renderChat(chatCol, data) {
        window.__currentConversationData = data;

        const pinnedHtml = data.message_epingle ? renderPinnedBanner(data.message_epingle, data) : '';

        chatCol.innerHTML = `
            <div class="msg-chat-header">
                <button type="button" class="msg-icon-btn msg-back-btn" title="Retour à la liste">
                    <i class="fa-solid fa-arrow-left"></i>
                </button>
                <img src="${escapeHtml(data.entete.photo)}" class="msg-conv-avatar" alt="">
                <div class="msg-chat-header-info">
                    <h3>${escapeHtml(data.entete.nom)}</h3>
                    <p>${escapeHtml(data.entete.sous_titre)}</p>
                </div>
                <div class="msg-chat-header-actions">
                    <button type="button" class="msg-icon-btn" title="Appel (bientôt disponible)">
                        <i class="fa-solid fa-phone"></i>
                    </button>
                </div>
            </div>

            ${pinnedHtml}

            <div class="msg-messages-body"></div>

            <div class="msg-reply-preview" style="display:none;"></div>

            <form class="msg-composer" autocomplete="off">
                <button type="button" class="msg-icon-btn msg-emoji-btn" title="Emoji">
                    <i class="fa-regular fa-face-smile"></i>
                </button>
                <button type="button" class="msg-icon-btn msg-attach-btn" title="Pièce jointe">
                    <i class="fa-solid fa-paperclip"></i>
                </button>
                <input type="file" class="msg-file-input" hidden accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.zip,.jpg,.jpeg,.png,.webp,.gif">
                <button type="button" class="msg-icon-btn msg-image-btn" title="Image">
                    <i class="fa-regular fa-image"></i>
                </button>
                <input type="file" class="msg-image-input" hidden accept=".jpg,.jpeg,.png,.webp,.gif">
                <input type="text" class="msg-composer-input" placeholder="Écrivez un message...">
                <button type="submit" class="msg-send-btn" disabled title="Envoyer">
                    <i class="fa-solid fa-paper-plane"></i>
                </button>
            </form>
        `;

        chatCol.querySelector(".msg-back-btn").addEventListener("click", function () {
            if (widgetEl) widgetEl.classList.remove("msg-widget--show-chat");
        });

        const emojiList = ["😀","😂","😍","👍","🙏","🎉","😢","🔥","❤️","👏"];
        const emojiBtn = chatCol.querySelector(".msg-emoji-btn");
        const input = chatCol.querySelector(".msg-composer-input");

        emojiBtn.addEventListener("click", function (e) {
            e.stopPropagation();
            let picker = chatCol.querySelector(".msg-emoji-picker");
            if (picker) { picker.remove(); return; }

            picker = document.createElement("div");
            picker.className = "msg-emoji-picker";
            picker.innerHTML = emojiList.map(em => `<span class="msg-emoji-option">${em}</span>`).join("");
            chatCol.querySelector(".msg-composer").appendChild(picker);

            picker.querySelectorAll(".msg-emoji-option").forEach(opt => {
                opt.addEventListener("click", function () {
                    input.value += this.textContent;
                    input.dispatchEvent(new Event("input"));
                    picker.remove();
                    input.focus();
                });
            });

            document.addEventListener("click", function closeP(ev) {
                if (!picker.contains(ev.target) && ev.target !== emojiBtn) {
                    picker.remove();
                    document.removeEventListener("click", closeP);
                }
            });
        });

        const messagesBody = chatCol.querySelector(".msg-messages-body");
        renderMessagesOnly(messagesBody, data.messages);
        messagesBody.scrollTop = messagesBody.scrollHeight;

        wireComposer(chatCol, currentConversationId);

        /* Wire bouton désépingler */
        const unpinBtn = chatCol.querySelector("[data-unpin]");
        if (unpinBtn) {
            unpinBtn.addEventListener("click", function (e) {
                e.stopPropagation();
                postAction({
                    action: "unpin_message",
                    id_conversation: currentConversationId
                }).then((res) => {
                    if (!res.success) {
                        msgToast("error", "Erreur", res.message);
                        return;
                    }
                    msgToast("success", "Message désépinglé", "");
                    refreshCurrentConversation();
                });
            });
        }

        /* Clic sur le bandeau → scroll vers le message original */
        const pinnedBanner = chatCol.querySelector(".msg-pinned-banner");
        if (pinnedBanner) {
            pinnedBanner.addEventListener("click", function (e) {
                if (e.target.closest("[data-unpin]")) return;
                const idMessage = this.dataset.pinnedId;
                if (!idMessage) return;
                const target = chatCol.querySelector(`.msg-bulle[data-id="${idMessage}"]`);
                if (target) {
                    target.scrollIntoView({ behavior: "smooth", block: "center" });
                    target.classList.add("msg-bulle--highlight");
                    setTimeout(() => target.classList.remove("msg-bulle--highlight"), 1200);
                } else {
                    msgToast("info", "Message original", "Ce message n'est plus dans la conversation.");
                }
            });
        }

        /* Gestion des groupes */
        if (data.type === "groupe") {
            wireGroupHeaderActions(chatCol, data);
        }
    }
       function renderPinnedBanner(messageEpingle, data) {
        if (!messageEpingle) return '';

        const monId = getMonId();
        const info = data.infos_correspondant || {};
        const estAdmin = (info.membres || []).some(
            m => m.id === monId && m.role === "admin"
        );

        const closeBtn = estAdmin
            ? `<button type="button" class="msg-pinned-close" title="Désépingler" data-unpin>
                   <i class="fa-solid fa-xmark"></i>
               </button>`
            : '';

        return `
            <div class="msg-pinned-banner" data-pinned-id="${messageEpingle.id_message}">
                <div class="msg-pinned-icon">
                    <i class="fa-solid fa-thumbtack"></i>
                </div>
                <div class="msg-pinned-content">
                    <div class="msg-pinned-header">
                        <strong>${escapeHtml(messageEpingle.auteur || 'Message épinglé')}</strong>
                    </div>
                    <div class="msg-pinned-text">${escapeHtml(messageEpingle.contenu || '')}</div>
                </div>
                ${closeBtn}
            </div>
        `;
    }
    /* ================================================================
       RENDU DES MESSAGES
       ================================================================ */

    function renderMessagesOnly(messagesBody, messages) {
        messagesBody.innerHTML = messages.map((m) => renderSingleMessage(m)).join("");
        wireMessageActions(messagesBody);
    }

    function renderSingleMessage(m) {
        const bulle = m.est_moi ? "msg-bulle msg-bulle--moi" : "msg-bulle msg-bulle--autre";

        let contenuHtml = "";

        if (m.parent_message_content) {
            contenuHtml += `
                <div class="msg-quote-block" data-reply-to="${m.reply_to_id || ''}">
                    <span class="msg-quote-author">${escapeHtml(m.parent_message_author || '')}</span>
                    <span class="msg-quote-text">${escapeHtml(m.parent_message_content)}</span>
                </div>
            `;
        }

        if (m.supprime) {
            contenuHtml += `<p class="msg-deleted">Message supprimé</p>`;
        } else if (m.type_message === "image" && m.media) {
            contenuHtml += `<img src="${escapeHtml(m.media.url)}" class="msg-media-image" alt="Image">`;
            if (m.contenu) contenuHtml += `<p>${linkifyText(escapeHtml(m.contenu))}</p>`;
        } else if (m.type_message === "document" && m.media) {
            contenuHtml += `
                <a href="${escapeHtml(m.media.url)}" target="_blank" class="msg-media-doc">
                    <i class="fa-solid fa-file-lines"></i>
                    <span>${escapeHtml(m.media.nom)}</span>
                </a>
            `;
        } else if (m.type_message === "systeme") {
            return `<div class="msg-system-message">${escapeHtml(m.contenu)}</div>`;
        } else {
            contenuHtml += `<p>${linkifyText(escapeHtml(m.contenu))}</p>`;
        }

        const statutIcon = m.statut === "lu"
            ? '<i class="fa-solid fa-check-double msg-status-read"></i>'
            : '<i class="fa-solid fa-check"></i>';

        const menu = !m.supprime ? `
            <button type="button" class="msg-menu-btn" data-id="${m.id_message}" data-moi="${m.est_moi ? 1 : 0}" data-contenu="${escapeHtml(m.contenu || '')}" data-type="${m.type_message}">
                <i class="fa-solid fa-ellipsis-vertical"></i>
            </button>
        ` : "";

        const adminBadge = m.auteur_est_admin
            ? `<span class="msg-admin-badge" title="Administrateur"><i class="fa-solid fa-crown"></i> Admin</span>`
            : '';

        return `
            <div class="${bulle}" data-id="${m.id_message}">
                <div class="msg-bulle-content">
                    ${!m.est_moi && adminBadge ? adminBadge : ''}
                    ${contenuHtml}
                    <div class="msg-bulle-meta">
                        <span>${escapeHtml(m.heure)}</span>
                        ${m.est_moi ? statutIcon : ""}
                        ${m.est_moi && adminBadge ? adminBadge : ''}
                    </div>
                </div>
                ${menu}
            </div>
        `;
    }
    /* ================================================================
       MENU CONTEXTUEL DES MESSAGES
       ================================================================ */

    function wireMessageActions(messagesBody) {
        messagesBody.querySelectorAll(".msg-menu-btn").forEach((btn) => {
            btn.addEventListener("click", function (e) {
                e.stopPropagation();
                openMessageMenu(this);
            });
        });

        messagesBody.querySelectorAll(".msg-link").forEach((a) => {
            a.addEventListener("click", function (e) {
                e.stopPropagation();
            });
        });

        messagesBody.querySelectorAll(".msg-quote-block").forEach((block) => {
            block.addEventListener("click", function () {
                const targetId = this.dataset.replyTo;
                if (!targetId) return;
                const target = messagesBody.querySelector(`.msg-bulle[data-id="${targetId}"]`);
                if (target) {
                    target.scrollIntoView({ behavior: "smooth", block: "center" });
                    target.classList.add("msg-bulle--highlight");
                    setTimeout(() => target.classList.remove("msg-bulle--highlight"), 1200);
                }
            });
        });
    }

    function openMessageMenu(btn) {
        document.querySelectorAll(".msg-context-menu").forEach(m => m.remove());

        const estMoi = btn.dataset.moi === "1";
        const idMessage = btn.dataset.id;
        const contenu = btn.dataset.contenu;
        const typeMessage = btn.dataset.type;

              const monId = getMonId();
        const estAdmin = (window.__currentConversationData?.infos_correspondant?.membres || []).some(
            m => m.id === monId && m.role === "admin"
        );
        const estGroupe = window.__currentConversationData?.type === "groupe";

        const pinAction = (estGroupe && estAdmin)
            ? { key: "pin", label: "Épingler", icon: "fa-thumbtack" }
            : null;

        const actions = estMoi
            ? [
                typeMessage === "texte" ? { key: "modifier", label: "Modifier", icon: "fa-pen" } : null,
                { key: "copier", label: "Copier", icon: "fa-copy" },
                { key: "repondre", label: "Répondre", icon: "fa-reply" },
                pinAction,
                { key: "supprimer", label: "Supprimer", icon: "fa-trash", danger: true },
            ].filter(Boolean)
            : [
                { key: "copier", label: "Copier", icon: "fa-copy" },
                { key: "repondre", label: "Répondre", icon: "fa-reply" },
                pinAction,
                { key: "signaler", label: "Signaler", icon: "fa-flag", danger: true },
            ].filter(Boolean);

        const menu = document.createElement("div");
        menu.className = "msg-context-menu";
        menu.innerHTML = actions.map(a => `
            <button type="button" class="msg-context-item ${a.danger ? 'danger' : ''}" data-action="${a.key}">
                <i class="fa-solid ${a.icon}"></i> ${a.label}
            </button>
        `).join("");

        document.body.appendChild(menu);

        const rect = btn.getBoundingClientRect();
        menu.style.top = (rect.bottom + 4) + "px";
        menu.style.left = (rect.left - 130) + "px";
        requestAnimationFrame(() => menu.classList.add("is-open"));

        menu.querySelectorAll(".msg-context-item").forEach((item) => {
            item.addEventListener("click", function () {
                handleMessageAction(this.dataset.action, idMessage, contenu, btn);
                menu.remove();
            });
        });

        setTimeout(() => {
            document.addEventListener("click", function closeMenu(e) {
                if (!menu.contains(e.target)) {
                    menu.remove();
                    document.removeEventListener("click", closeMenu);
                }
            });
        }, 0);
    }

    function handleMessageAction(action, idMessage, contenu, btn) {
        const bulle = btn.closest(".msg-bulle");

        if (action === "copier") {
            navigator.clipboard.writeText(contenu || "");
            return;
        }

        if (action === "repondre") {
            replyToMessage = { id: idMessage, contenu };
            showReplyPreview(contenu);
            return;
        }
                if (action === "pin") {
            postAction({
                action: "pin_message",
                id_conversation: currentConversationId,
                id_message: idMessage
            }).then((res) => {
                if (!res.success) {
                    msgToast("error", "Erreur", res.message);
                    return;
                }
                msgToast("success", "Message épinglé", "");
                refreshCurrentConversation();
            });
            return;
        }

        if (action === "signaler") {
            msgToast("success", "Message signalé", "Merci pour votre vigilance.");
            return;
        }

        if (action === "supprimer") {
            msgConfirm({
                title: "Supprimer ce message ?",
                message: "Cette action est irréversible.",
                okText: "Supprimer",
                cancelText: "Annuler",
                danger: true,
                onConfirm: () => {
                    postAction({ action: "delete_message", id_message: idMessage }).then((res) => {
                        if (res.success && bulle) {
                            bulle.querySelector(".msg-bulle-content").innerHTML = `
                                <p class="msg-deleted">Message supprimé</p>
                            `;
                            const menuBtn = bulle.querySelector(".msg-menu-btn");
                            if (menuBtn) menuBtn.remove();

                            msgToast("success", "Message supprimé", "");
                        } else {
                            msgToast("error", "Erreur", res.message || "Impossible de supprimer le message.");
                        }
                    });
                }
            });
            return;
        }

        if (action === "modifier") {
            msgConfirm({
                title: "Modifier le message",
                message: "Entrez le nouveau contenu du message :",
                okText: "Enregistrer",
                cancelText: "Annuler",
                input: true,
                inputValue: contenu || "",
                inputPlaceholder: "Nouveau contenu...",
                onInputConfirm: (nouveauContenu) => {
                    postAction({
                        action: "edit_message",
                        id_message: idMessage,
                        contenu: nouveauContenu
                    }).then((res) => {
                        if (res.success && bulle) {
                            const p = bulle.querySelector(".msg-bulle-content p");
                            if (p) p.innerHTML = linkifyText(escapeHtml(nouveauContenu));
                            msgToast("success", "Message modifié", "");
                        } else {
                            msgToast("error", "Erreur", res.message || "Impossible de modifier le message.");
                        }
                    });
                }
            });
        }
    }

    function showReplyPreview(contenu) {
        if (!widgetEl) return;
        const preview = widgetEl.querySelector(".msg-reply-preview");
        if (!preview) return;
        preview.style.display = "flex";
        preview.innerHTML = `
            <div class="msg-reply-preview-text">
                <i class="fa-solid fa-reply"></i>
                <span>${escapeHtml((contenu || "").substring(0, 60))}</span>
            </div>
            <button type="button" class="msg-reply-cancel"><i class="fa-solid fa-xmark"></i></button>
        `;
        preview.querySelector(".msg-reply-cancel").addEventListener("click", function () {
            replyToMessage = null;
            preview.style.display = "none";
        });
    }

    /* ================================================================
       COMPOSITEUR
       ================================================================ */

    function wireComposer(chatCol, idConversation) {
        const form = chatCol.querySelector(".msg-composer");
        const input = chatCol.querySelector(".msg-composer-input");
        const sendBtn = chatCol.querySelector(".msg-send-btn");
        const fileInput = chatCol.querySelector(".msg-file-input");
        const imageInput = chatCol.querySelector(".msg-image-input");
        const attachBtn = chatCol.querySelector(".msg-attach-btn");
        const imageBtn = chatCol.querySelector(".msg-image-btn");

        input.addEventListener("input", function () {
            if (this.value.trim().length > 0) {
                sendBtn.classList.add("is-visible");
                sendBtn.disabled = false;
            } else {
                sendBtn.classList.remove("is-visible");
                sendBtn.disabled = true;
            }
        });

        attachBtn.addEventListener("click", () => fileInput.click());
        imageBtn.addEventListener("click", () => imageInput.click());

        fileInput.addEventListener("change", function () {
            if (this.files[0]) sendFile(this.files[0], chatCol, idConversation);
        });
        imageInput.addEventListener("change", function () {
            if (this.files[0]) sendFile(this.files[0], chatCol, idConversation);
        });

        form.addEventListener("submit", function (e) {
            e.preventDefault();
            const texte = input.value.trim();
            if (texte === "") return;

            sendBtn.disabled = true;
            input.disabled = true;

            const payload = {
                action: "send_message",
                id_conversation: idConversation,
                contenu: texte,
            };
            if (replyToMessage) {
                payload.reply_to_id = replyToMessage.id;
            }

            postAction(payload)
                .then((res) => {
                    input.value = "";
                    input.disabled = false;
                    sendBtn.disabled = true;
                    sendBtn.classList.remove("is-visible");
                    replyToMessage = null;
                    const preview = chatCol.querySelector(".msg-reply-preview");
                    if (preview) preview.style.display = "none";

                    if (res.success) {
                        refreshCurrentConversation();
                    }
                })
                .catch(() => {
                    input.disabled = false;
                });
        });
    }

    function sendFile(file, chatCol, idConversation) {
        const formData = new FormData();
        formData.append("action", "send_message");
        formData.append("id_conversation", idConversation);
        formData.append("contenu", "");
        formData.append("fichier", file);

        postAction(formData, true).then((res) => {
            if (res.success) {
                refreshCurrentConversation();
            } else {
                msgToast("error", "Erreur d'envoi", res.message || "Impossible d'envoyer le fichier.");
            }
        });
    }

    /* ================================================================
       GESTION DES GROUPES
       ================================================================ */

    /* ----- Bouton "Nouveau groupe" dans le widget ----- */

    function wireGroupCreateButton(widget) {
        const btn = widget.querySelector(".msg-group-create-btn");
        if (!btn) return;
        if (btn.dataset.bound === "1") return;
        btn.dataset.bound = "1";
        btn.addEventListener("click", openCreateGroupPopover);
    }  /* ================================================================
       POPOVER ANCRÉ — helper générique
       ================================================================ */

    /**
     * Ouvre un popover ancré à un bouton, dans le conteneur donné.
     * @param {HTMLElement} container  - Le conteneur (dans le widget)
     * @param {string}      html       - Contenu HTML du popover
     * @param {HTMLElement} anchorBtn  - Le bouton qui l'a ouvert (pour la flèche)
     * @returns {HTMLElement}           - L'élément popover inséré
     */
    function openAnchoredPopover(container, html, anchorBtn) {
        if (!container) return null;

        // Ferme un éventuel popover déjà ouvert
        document.querySelectorAll(".msg-popover-anchor.is-open").forEach(el => {
            el.classList.remove("is-open");
            el.hidden = true;
            el.innerHTML = "";
        });

        container.innerHTML = html;
        container.hidden = false;

        // Position horizontale de la flèche, alignée sur le bouton
        if (anchorBtn && container.offsetParent) {
            const containerRect = container.getBoundingClientRect();
            const btnRect = anchorBtn.getBoundingClientRect();
            const arrowOffset = (btnRect.left + btnRect.width / 2) - containerRect.left;
            container.style.setProperty("--msg-popover-arrow-x", arrowOffset + "px");
        }

        requestAnimationFrame(() => container.classList.add("is-open"));

        // Ferme au clic extérieur
        setTimeout(() => {
            document.addEventListener("click", function outsideHandler(e) {
                if (!container.contains(e.target) && (!anchorBtn || !anchorBtn.contains(e.target))) {
                    container.classList.remove("is-open");
                    setTimeout(() => {
                        container.hidden = true;
                        container.innerHTML = "";
                    }, 200);
                    document.removeEventListener("click", outsideHandler);
                }
            });
        }, 0);

        // Ferme à Échap
        document.addEventListener("keydown", function escHandler(e) {
            if (e.key === "Escape") {
                container.classList.remove("is-open");
                setTimeout(() => {
                    container.hidden = true;
                    container.innerHTML = "";
                }, 200);
                document.removeEventListener("keydown", escHandler);
            }
        });

        return container;
    }

    /* ----- Modale "Créer un groupe" ----- */

    function openCreateGroupPopover() {
        const container = document.getElementById("msgCreateGroupPopover");
        const anchorBtn = widgetEl ? widgetEl.querySelector(".msg-group-create-btn") : null;

        if (!container) return;

        const html = `
            <div class="msg-modal-group__content">
                <div class="msg-modal-group__header">
                    <h3>Nouveau groupe</h3>
                    <button type="button" class="msg-modal-group__close" data-close>
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>

                <div class="msg-modal-group__body">
                    <div class="msg-form-group">
                        <label>Nom du groupe</label>
                        <input type="text" id="msgGroupName" placeholder="Ex. Équipe Marketing" maxlength="150">
                    </div>

                    <div class="msg-form-group">
                        <label>Photo (optionnel)</label>
                        <div class="msg-photo-upload">
                            <div class="msg-photo-preview" id="msgGroupPhotoPreview">
                                <i class="fa-solid fa-camera"></i>
                            </div>
                            <input type="file" id="msgGroupPhoto" accept=".jpg,.jpeg,.png,.webp,.gif" hidden>
                            <button type="button" class="msg-btn-light" id="msgGroupPhotoBtn">
                                Choisir une image
                            </button>
                        </div>
                    </div>

                    <div class="msg-form-group">
                        <label>Membres (recherchez vos connexions)</label>
                        <div class="msg-member-search">
                            <i class="fa-solid fa-magnifying-glass"></i>
                            <input type="text" id="msgGroupMemberSearch" placeholder="Rechercher...">
                        </div>
                        <div class="msg-member-results" id="msgGroupMemberResults"></div>
                        <div class="msg-selected-members" id="msgGroupSelectedMembers"></div>
                    </div>
                </div>

                <div class="msg-modal-group__footer">
                    <button type="button" class="msg-btn-light" data-close>Annuler</button>
                    <button type="button" class="msg-btn-primary" id="msgGroupCreateBtn">Créer le groupe</button>
                </div>
            </div>
        `;

        const popover = openAnchoredPopover(container, html, anchorBtn);
        if (!popover) return;

        const selected = new Set();
        const nameInput = popover.querySelector("#msgGroupName");
        const photoInput = popover.querySelector("#msgGroupPhoto");
        const photoBtn = popover.querySelector("#msgGroupPhotoBtn");
        const photoPreview = popover.querySelector("#msgGroupPhotoPreview");
        const searchInput = popover.querySelector("#msgGroupMemberSearch");
        const resultsEl = popover.querySelector("#msgGroupMemberResults");
        const selectedEl = popover.querySelector("#msgGroupSelectedMembers");
        const createBtn = popover.querySelector("#msgGroupCreateBtn");

        let photoFile = null;

        function closePopover() {
            container.classList.remove("is-open");
            setTimeout(() => {
                container.hidden = true;
                container.innerHTML = "";
            }, 200);
        }

        popover.querySelectorAll("[data-close]").forEach((el) => {
            el.addEventListener("click", closePopover);
        });

        photoBtn.addEventListener("click", () => photoInput.click());
        photoInput.addEventListener("change", function () {
            if (this.files[0]) {
                photoFile = this.files[0];
                const reader = new FileReader();
                reader.onload = (e) => {
                    photoPreview.innerHTML = `<img src="${e.target.result}" alt="">`;
                };
                reader.readAsDataURL(photoFile);
            }
        });

        let searchTimer = null;
        searchInput.addEventListener("input", function () {
            const q = this.value.trim();
            clearTimeout(searchTimer);
            if (q.length < 1) { resultsEl.innerHTML = ""; return; }

            searchTimer = setTimeout(() => {
                postAction({ action: "search", q }).then((res) => {
                    if (!res.success) return;
                    const users = (res.resultats || []).filter(r => r.type === "user");
                    if (!users.length) {
                        resultsEl.innerHTML = `<p class="msg-empty">Aucun résultat.</p>`;
                        return;
                    }
                    resultsEl.innerHTML = users.map(u => `
                        <div class="msg-member-result" data-id="${u.id}">
                            <img src="${escapeHtml(u.photo)}" alt="">
                            <div>
                                <strong>${escapeHtml(u.nom)}</strong>
                                <span>${escapeHtml(u.sous_titre)}</span>
                            </div>
                            <i class="fa-solid fa-plus"></i>
                        </div>
                    `).join("");

                    resultsEl.querySelectorAll(".msg-member-result").forEach(el => {
                        el.addEventListener("click", () => {
                            const id = parseInt(el.dataset.id, 10);
                            if (selected.has(id)) return;
                            selected.add(id);
                            renderSelected();
                            el.remove();
                        });
                    });
                });
            }, 300);
        });

        function renderSelected() {
            if (selected.size === 0) { selectedEl.innerHTML = ""; return; }

            const promises = Array.from(selected).map(id =>
                postAction({ action: "get_user_info", id_utilisateur: id })
            );

            Promise.all(promises).then(infos => {
                selectedEl.innerHTML = infos.map(info => {
                    const u = info.utilisateur;
                    return `
                        <div class="msg-selected-member" data-id="${u.id}">
                            <img src="${escapeHtml(u.photo)}" alt="">
                            <span>${escapeHtml(u.nom)}</span>
                            <button type="button" class="msg-selected-remove" data-id="${u.id}">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    `;
                }).join("");

                selectedEl.querySelectorAll(".msg-selected-remove").forEach(btn => {
                    btn.addEventListener("click", () => {
                        const id = parseInt(btn.dataset.id, 10);
                        selected.delete(id);
                        renderSelected();
                    });
                });
            });
        }

        createBtn.addEventListener("click", () => {
            const nom = nameInput.value.trim();
            if (nom.length < 2) {
                msgToast("warning", "Nom manquant", "Entrez un nom pour le groupe.");
                return;
            }
            if (selected.size < 1) {
                msgToast("warning", "Membres manquants", "Ajoutez au moins un membre.");
                return;
            }

            const fd = new FormData();
            fd.append("action", "create_group");
            fd.append("nom_groupe", nom);
            if (photoFile) fd.append("photo", photoFile);
            Array.from(selected).forEach(id => fd.append("membres[]", id));

            createBtn.disabled = true;
            createBtn.textContent = "Création...";

            postAction(fd, true).then(res => {
                createBtn.disabled = false;
                createBtn.textContent = "Créer le groupe";

                if (!res.success) {
                    msgToast("error", "Erreur", res.message || "Impossible de créer le groupe.");
                    return;
                }

                closePopover();
                msgToast("success", "Groupe créé", "");
                openChatWidget(res.id_conversation);
            });
        });
    }

    /* ----- En-tête de groupe : bouton menu ----- */

    function wireGroupHeaderActions(chatCol, data) {
        if (data.type !== "groupe") return;

        const actionsContainer = chatCol.querySelector(".msg-chat-header-actions");
        if (!actionsContainer) return;

        const info = data.infos_correspondant || {};
        const monId = getMonId();

        const estAdmin = (info.membres || []).some(
            m => m.id === monId && m.role === "admin"
        );

        actionsContainer.innerHTML = `
            <button type="button" class="msg-icon-btn msg-group-menu-btn" title="Options du groupe">
                <i class="fa-solid fa-ellipsis-vertical"></i>
            </button>
        `;

        const menuBtn = actionsContainer.querySelector(".msg-group-menu-btn");
        menuBtn.addEventListener("click", (e) => {
            e.stopPropagation();
            openGroupMenu(chatCol, data, estAdmin, menuBtn);
        });
    }

    function openGroupMenu(chatCol, data, estAdmin, menuBtn) {
        document.querySelectorAll(".msg-context-menu").forEach(m => m.remove());
        const options = [];

         if (estAdmin) {
            options.push({ key: "edit", label: "Modifier le groupe", icon: "fa-pen" });
            options.push({ key: "add-members", label: "Ajouter des membres", icon: "fa-user-plus" });
            options.push({ key: "invite-link", label: "Lien d'invitation", icon: "fa-link" });
            options.push({ key: "transfer", label: "Transférer le rôle", icon: "fa-crown" });
            options.push({ key: "ban-member", label: "Bannir un membre", icon: "fa-user-slash", danger: true });
        }

        options.push({ key: "leave", label: "Quitter le groupe", icon: "fa-right-from-bracket", danger: true });

        if (estAdmin) {
            options.push({ key: "delete", label: "Supprimer le groupe", icon: "fa-trash", danger: true });
        }
        const menu = document.createElement("div");
        menu.className = "msg-context-menu";
        menu.innerHTML = options.map(o => `
            <button type="button" class="msg-context-item ${o.danger ? 'danger' : ''}" data-action="${o.key}">
                <i class="fa-solid ${o.icon}"></i> ${o.label}
            </button>
        `).join("");

        document.body.appendChild(menu);

        const rect = menuBtn.getBoundingClientRect();
        menu.style.top = (rect.bottom + 6) + "px";
        menu.style.left = Math.max(8, rect.left - 180) + "px";
        requestAnimationFrame(() => menu.classList.add("is-open"));

        menu.querySelectorAll(".msg-context-item").forEach(item => {
            item.addEventListener("click", () => {
                const action = item.dataset.action;
                menu.remove();

                if (action === "edit")         openEditGroupModal(data);
                if (action === "ban-member")   openBanMemberModal(data);
                if (action === "add-members")  openAddMembersModal(data);
                if (action === "leave")        confirmLeaveGroup(data);
                if (action === "delete")       confirmDeleteGroup(data);
                if (action === "invite-link")   openInviteLinkModal(data);
                if (action === "transfer")      openTransferOwnershipModal(data, false);
            });
        });

        setTimeout(() => {
            document.addEventListener("click", function closeMenu(e) {
                if (!menu.contains(e.target)) {
                    menu.remove();
                    document.removeEventListener("click", closeMenu);
                }
            });
        }, 0);
    }

    /* ----- Modifier le groupe ----- */

    function openEditGroupModal(data) {
        const info = data.infos_correspondant;

        msgConfirm({
            title: "Modifier le groupe",
            message: "Entrez le nouveau nom du groupe :",
            okText: "Enregistrer",
            cancelText: "Annuler",
            input: true,
            inputValue: info.nom || "",
            inputPlaceholder: "Nom du groupe",
            onInputConfirm: (nouveauNom) => {
                const fd = new FormData();
                fd.append("action", "update_group");
                fd.append("id_conversation", data.id_conversation);
                fd.append("nom_groupe", nouveauNom);

                postAction(fd, true).then(res => {
                    if (!res.success) {
                        msgToast("error", "Erreur", res.message);
                        return;
                    }
                    msgToast("success", "Groupe modifié", "");
                    refreshCurrentConversation();
                });
            }
        });
    }

    /* ----- Ajouter des membres ----- */

    function openAddMembersModal(data) {
        const container = document.getElementById("msgCreateGroupPopover");
        const anchorBtn = widgetEl ? widgetEl.querySelector(".msg-group-menu-btn") : null;
        if (!container) return;

        const html = `
            <div class="msg-modal-group__content">
                <div class="msg-modal-group__header">
                    <h3>Ajouter des membres</h3>
                    <button type="button" class="msg-modal-group__close" data-close>
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div class="msg-modal-group__body">
                    <div class="msg-member-search">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input type="text" id="msgAddMemberSearch" placeholder="Rechercher des connexions...">
                    </div>
                    <div class="msg-member-results" id="msgAddMemberResults"></div>
                    <div class="msg-selected-members" id="msgAddMemberSelected"></div>
                </div>
                <div class="msg-modal-group__footer">
                    <button type="button" class="msg-btn-light" data-close>Annuler</button>
                    <button type="button" class="msg-btn-primary" id="msgAddMembersConfirm">Ajouter</button>
                </div>
            </div>
        `;

        const popover = openAnchoredPopover(container, html, anchorBtn);
        if (!popover) return;

        const selected = new Set();
        const searchInput = popover.querySelector("#msgAddMemberSearch");
        const resultsEl = popover.querySelector("#msgAddMemberResults");
        const selectedEl = popover.querySelector("#msgAddMemberSelected");
        const confirmBtn = popover.querySelector("#msgAddMembersConfirm");

        function closePopover() {
            container.classList.remove("is-open");
            setTimeout(() => { container.hidden = true; container.innerHTML = ""; }, 200);
        }

        popover.querySelectorAll("[data-close]").forEach(el => {
            el.addEventListener("click", closePopover);
        });

        let searchTimer = null;
        searchInput.addEventListener("input", function () {
            const q = this.value.trim();
            clearTimeout(searchTimer);
            if (q.length < 1) { resultsEl.innerHTML = ""; return; }

            searchTimer = setTimeout(() => {
                postAction({ action: "search", q }).then(res => {
                    if (!res.success) return;
                    const users = (res.resultats || []).filter(r => r.type === "user");
                    if (!users.length) {
                        resultsEl.innerHTML = `<p class="msg-empty">Aucun résultat.</p>`;
                        return;
                    }
                    resultsEl.innerHTML = users.map(u => `
                        <div class="msg-member-result" data-id="${u.id}">
                            <img src="${escapeHtml(u.photo)}" alt="">
                            <div>
                                <strong>${escapeHtml(u.nom)}</strong>
                                <span>${escapeHtml(u.sous_titre)}</span>
                            </div>
                            <i class="fa-solid fa-plus"></i>
                        </div>
                    `).join("");

                    resultsEl.querySelectorAll(".msg-member-result").forEach(el => {
                        el.addEventListener("click", () => {
                            const id = parseInt(el.dataset.id, 10);
                            if (selected.has(id)) return;
                            selected.add(id);
                            renderSelected();
                            el.remove();
                        });
                    });
                });
            }, 300);
        });

        function renderSelected() {
            if (selected.size === 0) { selectedEl.innerHTML = ""; return; }
            const promises = Array.from(selected).map(id =>
                postAction({ action: "get_user_info", id_utilisateur: id })
            );
            Promise.all(promises).then(infos => {
                selectedEl.innerHTML = infos.map(info => {
                    const u = info.utilisateur;
                    return `
                        <div class="msg-selected-member" data-id="${u.id}">
                            <img src="${escapeHtml(u.photo)}" alt="">
                            <span>${escapeHtml(u.nom)}</span>
                            <button type="button" class="msg-selected-remove" data-id="${u.id}">
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        </div>
                    `;
                }).join("");

                selectedEl.querySelectorAll(".msg-selected-remove").forEach(btn => {
                    btn.addEventListener("click", () => {
                        const id = parseInt(btn.dataset.id, 10);
                        selected.delete(id);
                        renderSelected();
                    });
                });
            });
        }

        confirmBtn.addEventListener("click", () => {
            if (selected.size === 0) {
                msgToast("warning", "Aucun membre", "Sélectionnez au moins une personne.");
                return;
            }

            const fd = new FormData();
            fd.append("action", "add_group_members");
            fd.append("id_conversation", data.id_conversation);
            Array.from(selected).forEach(id => fd.append("membres[]", id));

            confirmBtn.disabled = true;
            postAction(fd, true).then(res => {
                confirmBtn.disabled = false;
                if (!res.success) {
                    msgToast("error", "Erreur", res.message);
                    return;
                }
                closePopover();
                msgToast("success", "Membres ajoutés", "");
                refreshCurrentConversation();
            });
        });
    }

    /* ----- Quitter le groupe ----- */
    function confirmLeaveGroup(data) {
        const info = data.infos_correspondant || {};
        const monId = getMonId();
        const monRole = data.mon_role;

        const autresMembres = (info.membres || []).filter(
            m => m.id !== monId
        );

        if (monRole === "admin" && autresMembres.length > 0) {
            openTransferOwnershipModal(data, true);
            return;
        }

        const estDernierMembre = (monRole === "admin" && autresMembres.length === 0);

        msgConfirm({
            title: estDernierMembre ? "Supprimer le groupe ?" : "Quitter le groupe ?",
            message: estDernierMembre
                ? "Vous êtes le dernier membre. Quitter le groupe le supprimera définitivement."
                : "Vous ne recevrez plus les messages de ce groupe.",
            okText: estDernierMembre ? "Supprimer" : "Quitter",
            cancelText: "Annuler",
            danger: true,
            onConfirm: () => {
                postAction({ action: "leave_group", id_conversation: data.id_conversation }).then(res => {
                    if (!res.success) {
                        msgToast("error", "Erreur", res.message);
                        return;
                    }
                    msgToast("success", estDernierMembre ? "Groupe supprimé" : "Groupe quitté", "");
                    if (widgetEl) widgetEl.classList.remove("msg-widget--show-chat");
                    loadConversationsIntoList(widgetEl.querySelector(".msg-widget__list-body"));
                });
            }
        });
    }

    /* ----- Supprimer le groupe ----- */

    function confirmDeleteGroup(data) {
        msgConfirm({
            title: "Supprimer le groupe ?",
            message: "Cette action est irréversible. Tous les messages seront perdus.",
            okText: "Supprimer",
            cancelText: "Annuler",
            danger: true,
            onConfirm: () => {
                postAction({ action: "delete_group", id_conversation: data.id_conversation }).then(res => {
                    if (!res.success) {
                        msgToast("error", "Erreur", res.message);
                        return;
                    }
                    msgToast("success", "Groupe supprimé", "");
                    if (widgetEl) widgetEl.classList.remove("msg-widget--show-chat");
                    loadConversationsIntoList(widgetEl.querySelector(".msg-widget__list-body"));
                });
            }
        });
    }

    /* ================================================================
       ROUTE PLEIN ÉCRAN LÉGACY
       ================================================================ */

    window.initMessagesFullView = function () {
        const target = document.getElementById("messagesFullView");
        if (!target) return;

        const hash = window.location.hash.replace("#", "");
        const [route, queryString] = hash.split("?");
        const params = new URLSearchParams(queryString || "");
        const openId = parseInt(params.get("open"), 10);

        if (route === "messages" && openId > 0) {
            openChatWidget(openId);
        } else {
            openChatWidget(null);
        }
    };

    /* ================================================================
       API PUBLIQUE
       ================================================================ */

    window.msgOpenConversation = function (idConversation, opts) {
        openChatWidget(idConversation, opts || {});
    };

    window.openChat = window.msgOpenConversation;

    /* ================================================================
       INITIALISATION
       ================================================================ */

    document.addEventListener("DOMContentLoaded", initMessageTriggers);
    if (document.readyState !== "loading") {
        initMessageTriggers();
    }
        /* ----- Bannir un membre ----- */

    function openBanMemberModal(data) {
        const container = document.getElementById("msgCreateGroupPopover");
        const anchorBtn = widgetEl ? widgetEl.querySelector(".msg-group-menu-btn") : null;
        if (!container) return;

        const info = data.infos_correspondant || {};
        const monId = getMonId();
        const membres = (info.membres || []).filter(m => m.id !== monId && m.role !== "admin");

        if (membres.length === 0) {
            msgToast("info", "Aucun membre", "Il n'y a aucun membre à bannir (hors admins).");
            return;
        }

        const html = `
            <div class="msg-modal-group__content">
                <div class="msg-modal-group__header">
                    <h3>Bannir un membre</h3>
                    <button type="button" class="msg-modal-group__close" data-close>
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div class="msg-modal-group__body">
                    <p class="msg-ban-warning">
                        <i class="fa-solid fa-triangle-exclamation"></i>
                        Le membre banni ne pourra plus voir ni écrire dans ce groupe.
                    </p>
                    <div class="msg-member-results">
                        ${membres.map(m => `
                            <div class="msg-member-result msg-member-result--ban" data-id="${m.id}">
                                <img src="${escapeHtml(m.photo)}" alt="">
                                <div>
                                    <strong>${escapeHtml(m.nom)}</strong>
                                    <span>Membre</span>
                                </div>
                                <i class="fa-solid fa-user-slash"></i>
                            </div>
                        `).join("")}
                    </div>
                </div>
            </div>
        `;

        const popover = openAnchoredPopover(container, html, anchorBtn);
        if (!popover) return;

        function closePopover() {
            container.classList.remove("is-open");
            setTimeout(() => { container.hidden = true; container.innerHTML = ""; }, 200);
        }

        popover.querySelectorAll("[data-close]").forEach(el => {
            el.addEventListener("click", closePopover);
        });

        popover.querySelectorAll(".msg-member-result--ban").forEach(el => {
            el.addEventListener("click", () => {
                const idCible = parseInt(el.dataset.id, 10);
                const nomCible = el.querySelector("strong").textContent;

                closePopover();

                msgConfirm({
                    title: "Bannir " + nomCible + " ?",
                    message: "Cette action est définitive. Le membre ne pourra plus accéder au groupe.",
                    okText: "Bannir",
                    cancelText: "Annuler",
                    danger: true,
                    onConfirm: () => {
                        postAction({
                            action: "ban_group_member",
                            id_conversation: data.id_conversation,
                            id_utilisateur: idCible
                        }).then((res) => {
                            if (!res.success) {
                                msgToast("error", "Erreur", res.message);
                                return;
                            }
                            msgToast("success", "Membre banni", "");
                            refreshCurrentConversation();
                        });
                    }
                });
            });
        });
    }
    /* ================================================================
       LOT 2 — Transfert de propriété + Lien d'invitation
       ================================================================ */

    function openTransferOwnershipModal(data, apresTransfertQuitter) {
        const container = document.getElementById("msgCreateGroupPopover");
        const anchorBtn = widgetEl ? widgetEl.querySelector(".msg-group-menu-btn") : null;
        if (!container) return;

        const info = data.infos_correspondant || {};
        const monId = getMonId();
        const membres = (info.membres || []).filter(m => m.id !== monId);

        if (membres.length === 0) {
            msgToast("info", "Aucun membre", "Il n'y a aucun autre membre à qui transférer le rôle.");
            return;
        }

        const html = `
            <div class="msg-modal-group__content">
                <div class="msg-modal-group__header">
                    <h3>Transférer le rôle d'admin</h3>
                    <button type="button" class="msg-modal-group__close" data-close>
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div class="msg-modal-group__body">
                    <p class="msg-transfer-info">
                        <i class="fa-solid fa-circle-info"></i>
                        Choisissez le membre qui deviendra le nouvel administrateur du groupe.
                    </p>
                    <div class="msg-member-results">
                        ${membres.map(m => `
                            <div class="msg-member-result msg-member-result--transfer" data-id="${m.id}">
                                <img src="${escapeHtml(m.photo)}" alt="">
                                <div>
                                    <strong>${escapeHtml(m.nom)}</strong>
                                    <span>${m.role === "admin" ? "Administrateur" : "Membre"}</span>
                                </div>
                                <i class="fa-solid fa-crown"></i>
                            </div>
                        `).join("")}
                    </div>
                </div>
            </div>
        `;

        const popover = openAnchoredPopover(container, html, anchorBtn);
        if (!popover) return;

        function closePopover() {
            container.classList.remove("is-open");
            setTimeout(() => { container.hidden = true; container.innerHTML = ""; }, 200);
        }

        popover.querySelectorAll("[data-close]").forEach(el => {
            el.addEventListener("click", closePopover);
        });

        popover.querySelectorAll(".msg-member-result--transfer").forEach(el => {
            el.addEventListener("click", () => {
                const idCible = parseInt(el.dataset.id, 10);
                const nomCible = el.querySelector("strong").textContent;

                closePopover();

                msgConfirm({
                    title: "Transférer à " + nomCible + " ?",
                    message: apresTransfertQuitter
                        ? "Vous deviendrez membre, puis vous pourrez quitter le groupe."
                        : "Vous deviendrez simple membre de ce groupe.",
                    okText: "Transférer",
                    cancelText: "Annuler",
                    onConfirm: () => {
                        postAction({
                            action: "transfer_ownership",
                            id_conversation: data.id_conversation,
                            id_utilisateur: idCible
                        }).then(res => {
                            if (!res.success) {
                                msgToast("error", "Erreur", res.message);
                                return;
                            }
                            msgToast("success", "Rôle transféré", "");

                            if (apresTransfertQuitter) {
                                postAction({
                                    action: "get_conversation",
                                    id_conversation: data.id_conversation
                                }).then(res2 => {
                                    if (res2.success) {
                                        confirmLeaveGroup(res2);
                                    }
                                });
                            } else {
                                refreshCurrentConversation();
                            }
                        });
                    }
                });
            });
        });
    }
    function openInviteLinkModal(data) {
        const container = document.getElementById("msgCreateGroupPopover");
        const anchorBtn = widgetEl ? widgetEl.querySelector(".msg-group-menu-btn") : null;
        if (!container) return;

        const html = `
            <div class="msg-modal-group__content">
                <div class="msg-modal-group__header">
                    <h3>Lien d'invitation</h3>
                    <button type="button" class="msg-modal-group__close" data-close>
                        <i class="fa-solid fa-xmark"></i>
                    </button>
                </div>
                <div class="msg-modal-group__body">
                    <div class="msg-invite-loading">
                        <div class="msg-spinner"></div>
                    </div>
                    <div class="msg-invite-content" style="display:none;">
                        <p class="msg-transfer-info">
                            <i class="fa-solid fa-circle-info"></i>
                            Partagez ce lien avec les personnes que vous voulez inviter dans ce groupe.
                        </p>
                        <div class="msg-invite-box">
                            <input type="text" class="msg-invite-input" readonly value="">
                            <button type="button" class="msg-invite-copy" title="Copier">
                                <i class="fa-solid fa-copy"></i>
                            </button>
                        </div>
                        <div class="msg-invite-actions">
                            <button type="button" class="msg-btn-light msg-invite-regen">
                                <i class="fa-solid fa-rotate"></i> Régénérer
                            </button>
                            <label class="msg-invite-toggle">
                                <input type="checkbox" class="msg-invite-toggle-input">
                                <span class="msg-invite-toggle-slider"></span>
                                <span class="msg-invite-toggle-label">Lien actif</span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        `;

        const popover = openAnchoredPopover(container, html, anchorBtn);
        if (!popover) return;

        const loadingEl = popover.querySelector(".msg-invite-loading");
        const contentEl = popover.querySelector(".msg-invite-content");
        const inputEl   = popover.querySelector(".msg-invite-input");
        const copyBtn   = popover.querySelector(".msg-invite-copy");
        const regenBtn  = popover.querySelector(".msg-invite-regen");
        const toggleEl  = popover.querySelector(".msg-invite-toggle-input");

        function closePopover() {
            container.classList.remove("is-open");
            setTimeout(() => { container.hidden = true; container.innerHTML = ""; }, 200);
        }

        popover.querySelectorAll("[data-close]").forEach(el => {
            el.addEventListener("click", closePopover);
        });

        function chargerLien(regenerer) {
            loadingEl.style.display = "flex";
            contentEl.style.display = "none";

            postAction({
                action: "generate_invite_link",
                id_conversation: data.id_conversation,
                regenerer: regenerer ? 1 : 0
            }).then(res => {
                loadingEl.style.display = "none";

                if (!res.success) {
                    msgToast("error", "Erreur", res.message || "Impossible de récupérer le lien.");
                    closePopover();
                    return;
                }

                contentEl.style.display = "block";
                inputEl.value = res.lien;
                toggleEl.checked = (res.actif === 1);
            });
        }

        copyBtn.addEventListener("click", () => {
            inputEl.select();
            inputEl.setSelectionRange(0, 99999);
            navigator.clipboard.writeText(inputEl.value).then(() => {
                msgToast("success", "Lien copié", "");
            }).catch(() => {
                msgToast("error", "Erreur", "Impossible de copier le lien.");
            });
        });

        regenBtn.addEventListener("click", () => {
            msgConfirm({
                title: "Régénérer le lien ?",
                message: "L'ancien lien ne fonctionnera plus. Continuer ?",
                okText: "Régénérer",
                cancelText: "Annuler",
                onConfirm: () => chargerLien(true)
            });
        });

        toggleEl.addEventListener("change", () => {
            postAction({
                action: "toggle_invite",
                id_conversation: data.id_conversation
            }).then(res => {
                if (!res.success) {
                    msgToast("error", "Erreur", res.message);
                    toggleEl.checked = !toggleEl.checked;
                    return;
                }
                msgToast("success", res.actif === 1 ? "Lien activé" : "Lien désactivé", "");
            });
        });

        chargerLien(false);
    }
})();