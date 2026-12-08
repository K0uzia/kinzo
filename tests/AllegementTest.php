<?php
// SPDX-License-Identifier: GPL-3.0-or-later
declare(strict_types=1);

/**
 * Copies servies sans commentaires (App\Core\Allegement, décision du 2026-12-06) : php tests/AllegementTest.php
 * Commentaires, retraits et lignes vides partent (CSS : aussi les blancs sans effet) ; chaînes, url(), expressions
 * régulières et gabarits restent ;
 * une copie absente ou périmée n'est jamais servie en ligne, refaite sur le poste.
 */
require dirname(__DIR__) . '/app/Core/Allegement.php';

use App\Core\Allegement;

$echecs = 0;
$verifier = static function (bool $ok, string $cas) use (&$echecs): void {
    echo ($ok ? 'ok    ' : 'ÉCHEC ') . $cas . PHP_EOL;
    $echecs += $ok ? 0 : 1;
};

// ---------------------------------------------------------------- CSS
$css = "/* SPDX-License-Identifier: GPL-3.0-or-later */\n/* Titre\n   sur deux lignes. */\n.a {\n  content: \"/* pas un commentaire */\";\n  mask: url(//exemple.org/x.svg);\n  color: red; /* fin de ligne */\n}\n\n\n.b/**/.c { margin: 0 }\n";
$leger = Allegement::css($css);
$verifier(str_starts_with($leger, '/* SPDX-License-Identifier: GPL-3.0-or-later */'), 'CSS : ligne SPDX gardée');
$verifier(!str_contains($leger, 'Titre') && !str_contains($leger, 'fin de ligne'), 'CSS : commentaires retirés');
$verifier(str_contains($leger, 'content:"/* pas un commentaire */";'), 'CSS : chaîne qui ressemble à un commentaire gardée');
$verifier(str_contains($leger, 'mask:url(//exemple.org/x.svg);'), 'CSS : url() sans guillemets gardée');
$verifier(str_contains($leger, '.b.c{margin:0}') && !str_contains($leger, "\n\n") && !str_contains($leger, "\n  "), 'CSS : retraits et lignes vides retirés, sélecteurs collés comme dans la source');
$fin = Allegement::css(".a :hover , .b > .c {\n  font: 700 1rem/1 var(--f, serif);\n  content: \"a : b ; c\";\n  margin: calc(1px + 2px) auto;\n}\n@media screen and (min-width: 64rem) {\n  .d:not(.e) .f { color: red }\n}\n");
$verifier($fin === ".a :hover,.b > .c{font:700 1rem/1 var(--f,serif);content:\"a : b ; c\";margin:calc(1px + 2px) auto}@media screen and (min-width:64rem){.d:not(.e) .f{color:red}}\n", 'CSS : blancs sans effet retirés, espaces qui comptent gardées (descendant, « and ( », calc, chaînes)');

// ---------------------------------------------------------------- JS
$js = "// SPDX-License-Identifier: GPL-3.0-or-later\n(() => {\n  // commentaire\n  const r = /a\\/*b[/*]/g; /* bloc */\n  const s = 'x // y';\n  const t = `a /* \${ { b: 1 }.b } */ c\n    d`;\n  const u = 6 / 2 / 3;\n  return r /* sur\n  deux lignes */\n  + s;\n})();\n";
$leger = Allegement::js($js);
$verifier(str_starts_with($leger, '// SPDX-License-Identifier: GPL-3.0-or-later'), 'JS : ligne SPDX gardée');
$verifier(!str_contains($leger, 'commentaire') && !str_contains($leger, 'bloc') && !str_contains($leger, 'sur'), 'JS : commentaires retirés');
$verifier(str_contains($leger, 'const r=/a\\/*b[/*]/g;'), 'JS : expression régulière avec /* gardée');
$verifier(str_contains($leger, "const s='x // y';"), 'JS : chaîne avec // gardée');
$verifier(str_contains($leger, "const t=`a /* \${{b:1}.b } */ c\n    d`;"), 'JS : gabarit multiligne gardé tel quel, retrait compris');
$verifier(str_contains($leger, 'const u=6 / 2 / 3;'), 'JS : divisions gardées');
$verifier(str_contains($leger, "return r\n+ s;"), 'JS : commentaire sur plusieurs lignes remplacé par une fin de ligne (points-virgules automatiques inchangés)');
$verifier(Allegement::js("if (a === b) { x = y ? 1 : -2; f(c, d => e <= g); }\nreturn 'a : b' + c - -d;\n") === "if(a===b){x=y ? 1:-2;f(c,d=> e <=g);}\nreturn 'a : b' + c - -d;\n", 'JS : espaces retirées autour de { } ( ) , ; : =, gardées ailleurs (signes, chaînes, mots)');

// ---------------------------------------------------------------- copie servie
$public = sys_get_temp_dir() . '/kinzo-allegement-' . bin2hex(random_bytes(4));
mkdir($public . '/assets/css', 0775, true);
file_put_contents($public . '/assets/css/essai.css', "/* note */\n.a { color: red; }\n");
$verifier(Allegement::servie($public, '/assets/css/essai.css', false) === null, 'en ligne : copie absente, la source est servie');
$verifier(Allegement::servie($public, '/assets/css/essai.css', true) === '/assets/min/css/essai.css'
    && file_get_contents($public . '/assets/min/css/essai.css') === ".a{color:red}\n", 'sur le poste : copie faite à la volée, sans commentaire');
$verifier(Allegement::servie($public, '/assets/css/essai.css', false) === '/assets/min/css/essai.css', 'en ligne : copie présente, servie');
file_put_contents($public . '/assets/css/essai.css', ".a { color: blue; }\n");
touch($public . '/assets/css/essai.css', time() + 5);
clearstatcache();
$verifier(Allegement::servie($public, '/assets/css/essai.css', true) === '/assets/min/css/essai.css'
    && str_contains((string) file_get_contents($public . '/assets/min/css/essai.css'), 'blue'), 'sur le poste : source modifiée, copie refaite');
$verifier(Allegement::servie($public, '/assets/polices/x.woff2', true) === null && Allegement::servie($public, '/assets/css/../x.css', true) === null, 'autre fichier ou chemin douteux : jamais de copie');
unlink($public . '/assets/css/essai.css');
Allegement::tout($public);
$verifier(!is_file($public . '/assets/min/css/essai.css'), 'source disparue : sa copie est retirée');
foreach (['/assets/min/css', '/assets/min/js', '/assets/min', '/assets/css', '/assets'] as $d) {
    if (is_dir($public . $d)) {
        rmdir($public . $d);
    }
}
rmdir($public);

echo $echecs === 0 ? "Tout est bon.\n" : "$echecs échec(s).\n";
exit($echecs === 0 ? 0 : 1);
