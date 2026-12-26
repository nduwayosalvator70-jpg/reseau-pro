<?php

function sendResponse(bool $success, string $message, array $data = []) {
    echo json_encode([
        "success" => $success,
        "message" => $message,
        "data"    => $data
    ]);
    exit;
}
/**
 * Transforme un texte en slug URL-safe.
 * Conserve les lettres Unicode (FR, Kirundi, etc.).
 */
function slugify(string $text): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }

    $text = mb_strtolower($text, 'UTF-8');

    /* Remplace tout ce qui n'est ni lettre ni chiffre par un tiret */
    $text = preg_replace('/[^\p{L}\p{N}]+/u', '-', $text);

    $text = trim($text, '-');

    return mb_substr($text, 0, 120);
}

/**
 * Extrait les #hashtags d'un texte.
 *
 * Règles :
 *  - 2 à 50 caractères par tag
 *  - Lettres Unicode + chiffres + _ + -
 *  - Pas de doublons dans la même publication
 *  - Max 10 tags par publication
 *  - Retourne [ ['nom_tag' => ..., 'slug' => ...], ... ]
 */
function extractTags(string $contenu, int $maxTags = 10): array
{
    $contenu = trim($contenu);

    if ($contenu === '') {
        return [];
    }

    if (!preg_match_all('/#([\p{L}\p{N}_-]{2,50})/u', $contenu, $matches)) {
        return [];
    }

    $tags = [];
    $seen = [];

    foreach ($matches[1] as $rawTag) {

        $nomTag = trim($rawTag);
        if ($nomTag === '') {
            continue;
        }

        $slug = slugify($nomTag);
        if ($slug === '') {
            continue;
        }

        /* Éviter les doublons dans la même publication */
        if (isset($seen[$slug])) {
            continue;
        }
        $seen[$slug] = true;

        $tags[] = [
            'nom_tag' => mb_substr($nomTag, 0, 100),
            'slug'    => $slug,
        ];

        if (count($tags) >= $maxTags) {
            break;
        }
    }

    return $tags;
}