<?php
declare(strict_types=1);

namespace App\Core;

/** Gabarits PHP de templates/ : contenu capturé puis inséré dans un gabarit de page ($content, déjà échappé par le contenu). */
final class View
{
    /** @param array<string, mixed> $data */
    public static function render(string $template, array $data = [], ?string $layout = null): void
    {
        $content = self::capture($template, $data);
        echo $layout === null ? $content : self::compacter(self::capture($layout, $data + ['content' => $content]));
    }

    /**
     * Page complète servie sans les retraits des gabarits (blancs entre un saut de ligne et une balise) : 2 à 3 % du HTML
     * compressé d'une fiche (objectif de 100 Ko par page). Rendu identique : un blanc qui suit un saut de ligne ne se voit
     * que dans un texte préformaté (white-space pre, pre-wrap ou break-spaces), que le site n'emploie que dans les champs ;
     * le saut de ligne reste (même nœud de texte, même espace entre deux éléments en ligne). textarea, pre, script et style
     * sont recopiés tels quels. Échec de l'expression (limite de PCRE) : la page part telle quelle.
     */
    public static function compacter(string $html): string
    {
        return preg_replace_callback(
            '#(<(textarea|pre|script|style)\b[^>]*>.*?</\2>)|\n[ \t]+(?=<)#is',
            static fn (array $m): string => ($m[1] ?? '') !== '' ? $m[1] : "\n",
            $html
        ) ?? $html;
    }

    /** @param array<string, mixed> $data */
    public static function capture(string $template, array $data = []): string
    {
        // Nom de gabarit écrit dans le code, jamais tiré de la requête : refusé s'il sort de templates/.
        if (preg_match('#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#', $template) !== 1) {
            throw new \InvalidArgumentException("Nom de gabarit invalide : $template");
        }
        $__file = ROOT . '/templates/' . $template . '.php';
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
