<?php

declare(strict_types=1);

/**
 * Liefert den vollstaendigen serverseitigen Template-Quelltext der App in
 * Render-Reihenfolge: index.php, dabei werden die require-Zeilen fuer
 * Partials durch den jeweiligen Partial-Inhalt ersetzt. Contract-Tests
 * koennen so Marker und deren Reihenfolge unabhaengig davon pruefen, in
 * welchem Partial sie liegen.
 */
function flzrecruitment_template_source(string $appRoot): string
{
    $dir = $appRoot . '/templates';
    $src = (string)file_get_contents($dir . '/index.php');
    return (string)preg_replace_callback(
        "/require __DIR__ \\. '(\/partials\/[^']+\.php)';/",
        static function (array $m) use ($dir): string {
            return (string)file_get_contents($dir . $m[1]);
        },
        $src
    );
}
