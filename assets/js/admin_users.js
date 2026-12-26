let page = 1;
let search = "";
let selectedUser = null;
let debounceTimer = null;

const list = document.getElementById("list");
const details = document.getElementById("details");

// 🔥 LOADING UI
function showLoading() {
    list.innerHTML = `<p style="padding:10px;">Chargement...</p>`;
}

// LOAD USERS
async function loadUsers(reset = false) {

    showLoading();

    try {

        const url = BASE_URL + "api/admin/users.php?page=" + page +
            "&search=" + encodeURIComponent(search);

        const res = await fetch(url);
        const json = await res.json();

        if (!json.success) {
            list.innerHTML = `<p style="color:red;padding:10px;">${json.message}</p>`;
            return;
        }

        if (reset) list.innerHTML = "";

        json.data.forEach(u => {

            const div = document.createElement("div");
            div.className = "user";

            div.innerHTML = `
                <b>${u.nom} ${u.prenom}</b><br>
                <small>${u.email}</small><br>
                <span>${u.statut_compte}</span>
            `;

            div.onclick = () => showUser(u, div);

            list.appendChild(div);
        });

    } catch (error) {
        console.error(error);
        list.innerHTML = `<p style="color:red;padding:10px;">Erreur de chargement</p>`;
    }
}

// SHOW DETAILS
function showUser(u, el) {

    selectedUser = u.id_utilisateur;

    document.querySelectorAll(".user").forEach(x => x.style.background = "");
    el.style.background = "#eaeaea";

    details.innerHTML = `
        <h2>${u.nom} ${u.prenom}</h2>
        <p>Email: ${u.email}</p>
        <p>Status: <b id="status">${u.statut_compte}</b></p>

        <button onclick="blockUser()">Bloquer</button>
        <button onclick="unblockUser()">Débloquer</button>
    `;
}

// BLOCK
async function blockUser() {
    await updateStatus("block");
}

// UNBLOCK
async function unblockUser() {
    await updateStatus("unblock");
}

// UPDATE STATUS
async function updateStatus(action) {

    const res = await fetch(BASE_URL + "api/admin/user_status.php", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
            id: selectedUser,
            action: action
        })
    });

    const json = await res.json();

    if (json.success) {
        document.getElementById("status").innerText = json.status;
        loadUsers(true); // refresh liste
    } else {
        alert(json.message);
    }
}

// 🔥 SEARCH AVEC DEBOUNCE (300ms)
document.getElementById("search").addEventListener("input", (e) => {

    clearTimeout(debounceTimer);

    debounceTimer = setTimeout(() => {

        search = e.target.value;
        page = 1;
        loadUsers(true);

    }, 300);
});

// INIT
loadUsers();