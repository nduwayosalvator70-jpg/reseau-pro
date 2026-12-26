
<?php

require_once __DIR__ . '/env.php';

// Charger les variables secrètes depuis .env
Env::load(__DIR__ . '/../.env');

// Ne jamais utiliser une clé de remplacement.
$key = $_ENV['MSG_ENCRYPTION_KEY'] ?? '';

if ($key === '') {
    throw new RuntimeException(
        'La clé de chiffrement MSG_ENCRYPTION_KEY est absente.'
    );
}

define('MSG_ENCRYPTION_KEY', $key);
define('MSG_ENCRYPTION_CIPHER', 'aes-256-cbc');

/**
 * Chiffre un message.
 */
function chiffrerMessage(?string $texteClair): ?string
{
    if ($texteClair === null || $texteClair === '') {
        return $texteClair;
    }

    $ivLen = openssl_cipher_iv_length(MSG_ENCRYPTION_CIPHER);
    $iv = random_bytes($ivLen);
    $cle = hash('sha256', MSG_ENCRYPTION_KEY, true);

    $chiffre = openssl_encrypt(
        $texteClair,
        MSG_ENCRYPTION_CIPHER,
        $cle,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($chiffre === false) {
        return null;
    }

    return base64_encode($iv . $chiffre);
}

/**
 * Déchiffre un message.
 */
function dechiffrerMessage(?string $texteChiffre): ?string
{
    if ($texteChiffre === null || $texteChiffre === '') {
        return $texteChiffre;
    }

    $donnees = base64_decode($texteChiffre, true);

    if ($donnees === false) {
        return $texteChiffre;
    }

    $ivLen = openssl_cipher_iv_length(MSG_ENCRYPTION_CIPHER);

    if (strlen($donnees) <= $ivLen) {
        return $texteChiffre;
    }

    $iv = substr($donnees, 0, $ivLen);
    $corps = substr($donnees, $ivLen);
    $cle = hash('sha256', MSG_ENCRYPTION_KEY, true);

    $clair = openssl_decrypt(
        $corps,
        MSG_ENCRYPTION_CIPHER,
        $cle,
        OPENSSL_RAW_DATA,
        $iv
    );

    return $clair === false ? $texteChiffre : $clair;
}
