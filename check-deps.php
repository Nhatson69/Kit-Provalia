<?php
// check-deps.php — vérifie l'architecture du dossier src/ sans aucune dépendance.
// Usage : php check-deps.php [--graphe]
//
// Il signale :
//   1. les dépendances interdites entre couches (règles ci-dessous) ;
//   2. les classes qui ne sont rangées dans aucune couche ;
//   3. l'usage d'éléments techniques interdits dans une couche (PDO, fichiers, mail…) ;
//   4. les dépendances cycliques entre classes, même cachées dans une chaîne de caractères.
// Code de sortie : 0 si tout est conforme, 1 sinon (utilisable en CI à la séance 4).

// ---------------------------------------------------------------- Configuration
const RACINE = 'Provalia\\';

// Couche => couches dont elle a le droit de dépendre
const REGLES = [
    'Domaine'        => [],
    'Application'    => ['Domaine'],
    'Infrastructure' => ['Application', 'Domaine'],
];

// Éléments techniques interdits par couche (classes ou fonctions PHP)
const INTERDITS = [
    'Domaine'     => ['PDO', 'PDOStatement', 'PDOException', 'file_put_contents', 'file_get_contents', 'fopen', 'fwrite', 'mail', 'json_encode'],
    'Application' => ['PDO', 'PDOStatement', 'PDOException', 'file_put_contents', 'file_get_contents', 'fopen', 'fwrite', 'mail', 'json_encode'],
];

// Classes autorisées hors couches : le point d'entrée qui assemble l'application
// (« composition root »). Il peut dépendre de tout, mais aucune couche ne peut dépendre de lui.
const HORS_COUCHES_AUTORISEES = ['Provalia\\GestionCommande'];

// ---------------------------------------------------------------- Analyse
$dossier = __DIR__ . '/src';
$fichiers = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS));

$classes = [];   // FQCN => ['fichier' => ..., 'jetons' => ..., 'ns' => ..., 'imports' => ...]
foreach ($fichiers as $f) {
    if ($f->getExtension() !== 'php') {
        continue;
    }
    $analyse = analyser(file_get_contents($f->getPathname()));
    if ($analyse['classe'] === null) {
        continue;
    }
    $fqcn = ltrim($analyse['ns'] . '\\' . $analyse['classe'], '\\');
    $analyse['fichier'] = substr($f->getPathname(), strlen(__DIR__) + 1);
    $classes[$fqcn] = $analyse;
}
ksort($classes);

$graphe = [];       // FQCN => [FQCN dépendance => true]
$interditsVus = []; // FQCN => [élément => true]
$parChaine = [];    // FQCN => [FQCN => true] dépendances découvertes dans une chaîne
$connues = array_keys($classes);
$connuesMin = array_change_key_case(array_flip($connues));

foreach ($classes as $fqcn => $a) {
    $graphe[$fqcn] = [];
    $couche = couche($fqcn);
    $interditsCouche = array_map('strtolower', INTERDITS[$couche] ?? []);
    foreach ($a['references'] as [$brut, $type]) {
        if ($type === 'chaine') {
            $nom = strtolower(ltrim(str_replace('\\\\', '\\', $brut), '\\'));
            if (isset($connuesMin[$nom])) {
                $cible = $connues[$connuesMin[$nom]];
                if ($cible !== $fqcn) {
                    $graphe[$fqcn][$cible] = true;
                    $parChaine[$fqcn][$cible] = true;
                }
            }
            continue;
        }
        $resolu = resoudre($brut, $a['ns'], $a['imports']);
        $nu = strtolower(ltrim($brut, '\\'));
        if (in_array($nu, $interditsCouche, true) || in_array(strtolower($resolu), $interditsCouche, true)) {
            $interditsVus[$fqcn][ltrim($brut, '\\')] = true;
        }
        if (isset($connuesMin[strtolower($resolu)])) {
            $cible = $connues[$connuesMin[strtolower($resolu)]];
            if ($cible !== $fqcn) {
                $graphe[$fqcn][$cible] = true;
            }
        }
    }
}

// ---------------------------------------------------------------- Règles de couches
$violations = [];
$horsCouches = [];
foreach ($graphe as $source => $deps) {
    $cs = couche($source);
    if ($cs === null) {
        if (!in_array($source, HORS_COUCHES_AUTORISEES, true)) {
            $horsCouches[] = $source;
        }
        continue;
    }
    foreach (array_keys($deps) as $cible) {
        $cc = couche($cible);
        if ($cc === $cs) {
            continue;
        }
        if ($cc === null) {
            $violations[] = "$source ($cs) dépend de $cible, qui n'est dans aucune couche";
        } elseif (!in_array($cc, REGLES[$cs], true)) {
            $violations[] = "$source ($cs) dépend de $cible ($cc) : interdit";
        }
    }
}
foreach ($interditsVus as $source => $elements) {
    $violations[] = "$source (" . couche($source) . ') utilise un élément technique interdit : ' . implode(', ', array_keys($elements));
}

// ---------------------------------------------------------------- Cycles (Tarjan)
$cycles = composantesFortementConnexes($graphe);

// ---------------------------------------------------------------- Rapport
echo "Analyse de src/ : " . count($classes) . " classe(s)\n\n";
printf("%-16s %8s %8s %8s %8s\n", 'Couche', 'Classes', 'Ca', 'Ce', 'I');
foreach (array_merge(array_keys(REGLES), [null]) as $c) {
    $membres = array_filter($connues, fn($x) => couche($x) === $c);
    if ($c === null && !$membres) {
        continue;
    }
    [$ca, $ce] = couplageCouche($c, $graphe);
    $i = ($ca + $ce) > 0 ? number_format($ce / ($ca + $ce), 2) : '-';
    printf("%-16s %8d %8d %8d %8s\n", $c ?? '(hors couches)', count($membres), $ca, $ce, $i);
}
echo "Ca : dépendances entrantes, Ce : dépendances sortantes, I = Ce / (Ca + Ce)\n\n";

if (in_array('--graphe', $argv, true)) {
    echo "Graphe des dépendances :\n";
    foreach ($graphe as $s => $deps) {
        echo "  $s\n";
        foreach (array_keys($deps) as $d) {
            echo "      -> $d" . (isset($parChaine[$s][$d]) ? '   (référence dans une chaîne)' : '') . "\n";
        }
    }
    echo "\n";
}

$erreurs = 0;
if ($horsCouches) {
    $erreurs += count($horsCouches);
    echo "CLASSES HORS COUCHES (" . count($horsCouches) . ") — rangez-les dans Domaine, Application ou Infrastructure :\n";
    foreach ($horsCouches as $h) {
        echo "  - $h\n";
    }
    echo "\n";
}
if ($violations) {
    $erreurs += count($violations);
    echo "VIOLATIONS (" . count($violations) . ") :\n";
    foreach ($violations as $v) {
        echo "  - $v\n";
    }
    echo "\n";
}
if ($cycles) {
    $erreurs += count($cycles);
    echo "CYCLES (" . count($cycles) . ") :\n";
    foreach ($cycles as $cycle) {
        echo "  - " . implode(' <-> ', $cycle) . "\n";
    }
    echo "\n";
}
foreach ($parChaine as $s => $cibles) {
    foreach (array_keys($cibles) as $c) {
        echo "ATTENTION : $s référence $c dans une chaîne de caractères (dépendance cachée)\n";
    }
}

echo $erreurs === 0 ? "RÉSULTAT : architecture conforme, 0 violation, 0 cycle.\n" : "RÉSULTAT : $erreurs problème(s).\n";
exit($erreurs === 0 ? 0 : 1);

// ---------------------------------------------------------------- Fonctions
function couche(string $fqcn): ?string
{
    foreach (array_keys(REGLES) as $c) {
        if (str_starts_with($fqcn, RACINE . $c . '\\')) {
            return $c;
        }
    }
    return null;
}

function analyser(string $code): array
{
    $jetons = token_get_all($code);
    $ns = '';
    $imports = [];
    $classe = null;
    $references = [];
    $precedent = null;   // dernier jeton significatif
    $n = count($jetons);
    for ($i = 0; $i < $n; $i++) {
        $t = $jetons[$i];
        $id = is_array($t) ? $t[0] : null;
        $texte = is_array($t) ? $t[1] : $t;
        if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        if ($id === T_NAMESPACE) {
            [$ns, $i] = lireNom($jetons, $i + 1);
            $precedent = ';';
            continue;
        }
        if ($id === T_USE && $classe === null) {
            [$nom, $i] = lireNom($jetons, $i + 1);
            $alias = substr($nom, strrpos('\\' . $nom, '\\'));
            // use X as Y ;
            while ($i < $n && $jetons[$i] !== ';') {
                if (is_array($jetons[$i]) && $jetons[$i][0] === T_AS) {
                    [$alias, $i] = lireNom($jetons, $i + 1);
                    continue;
                }
                $i++;
            }
            $imports[strtolower($alias)] = ltrim($nom, '\\');
            $precedent = ';';
            continue;
        }
        if (in_array($id, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && $precedent !== '::' && $classe === null) {
            [$classe, $i] = lireNom($jetons, $i + 1);
            $precedent = 'decl';
            continue;
        }
        if ($id === T_CONSTANT_ENCAPSED_STRING) {
            $references[] = [trim($texte, '\'"'), 'chaine'];
        } elseif (in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true)) {
            $ignorer = in_array($precedent, ['->', '?->', '::', 'function', 'const', 'decl'], true);
            if (!$ignorer) {
                $references[] = [$texte, 'nom'];
            }
        }
        $precedent = match (true) {
            $id === T_OBJECT_OPERATOR => '->',
            $id === T_NULLSAFE_OBJECT_OPERATOR => '?->',
            $id === T_DOUBLE_COLON => '::',
            $id === T_FUNCTION => 'function',
            $id === T_CONST => 'const',
            default => $texte,
        };
    }
    return ['ns' => $ns, 'imports' => $imports, 'classe' => $classe, 'references' => $references];
}

function lireNom(array $jetons, int $i): array
{
    $nom = '';
    $n = count($jetons);
    while ($i < $n && is_array($jetons[$i]) && $jetons[$i][0] === T_WHITESPACE) {
        $i++;
    }
    while ($i < $n && is_array($jetons[$i])
        && in_array($jetons[$i][0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NS_SEPARATOR], true)) {
        $nom .= $jetons[$i][1];
        $i++;
    }
    return [$nom, $i];
}

function resoudre(string $brut, string $ns, array $imports): string
{
    if ($brut[0] === '\\') {
        return ltrim($brut, '\\');
    }
    $premier = strtolower(explode('\\', $brut)[0]);
    if (isset($imports[$premier])) {
        $reste = substr($brut, strlen($premier));
        return $imports[$premier] . $reste;
    }
    return ltrim($ns . '\\' . $brut, '\\');
}

function couplageCouche(?string $c, array $graphe): array
{
    $ca = [];
    $ce = [];
    foreach ($graphe as $s => $deps) {
        foreach (array_keys($deps) as $d) {
            if (couche($s) === $c && couche($d) !== $c) {
                $ce[$d] = true;
            }
            if (couche($d) === $c && couche($s) !== $c) {
                $ca[$s] = true;
            }
        }
    }
    return [count($ca), count($ce)];
}

function composantesFortementConnexes(array $graphe): array
{
    $index = 0;
    $pile = [];
    $surPile = [];
    $indices = [];
    $bas = [];
    $resultat = [];
    $visiter = function (string $v) use (&$visiter, &$index, &$pile, &$surPile, &$indices, &$bas, &$resultat, $graphe): void {
        $indices[$v] = $bas[$v] = $index++;
        $pile[] = $v;
        $surPile[$v] = true;
        foreach (array_keys($graphe[$v] ?? []) as $w) {
            if (!isset($indices[$w])) {
                $visiter($w);
                $bas[$v] = min($bas[$v], $bas[$w]);
            } elseif (!empty($surPile[$w])) {
                $bas[$v] = min($bas[$v], $indices[$w]);
            }
        }
        if ($bas[$v] === $indices[$v]) {
            $composante = [];
            do {
                $w = array_pop($pile);
                $surPile[$w] = false;
                $composante[] = $w;
            } while ($w !== $v);
            if (count($composante) > 1) {
                sort($composante);
                $resultat[] = $composante;
            }
        }
    };
    foreach (array_keys($graphe) as $v) {
        if (!isset($indices[$v])) {
            $visiter($v);
        }
    }
    return $resultat;
}
