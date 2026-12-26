<?php include '../../config/config.php'; ?>

<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<title>Admin Users</title>

<script>
const BASE_URL = "<?php echo BASE_URL; ?>";
</script>

<style>
body { margin:0; font-family: Arial; display:flex; height:100vh; }

#sidebar {
    width: 320px;
    border-right: 1px solid #ddd;
    overflow-y: auto;
}

.user {
    padding: 12px;
    border-bottom: 1px solid #eee;
    cursor: pointer;
}

.user:hover {
    background: #f5f5f5;
}

#details {
    flex:1;
    padding: 20px;
}
</style>

</head>

<body>

<div id="sidebar">
    <input id="search" placeholder="Recherche..." style="width:100%;padding:10px;">
    <div id="list"></div>
</div>

<div id="details">
    <h3>Sélectionnez un utilisateur</h3>
</div>

<script src="<?php echo ASSETS_URL; ?>js/admin_users.js"></script>

</body>
</html>