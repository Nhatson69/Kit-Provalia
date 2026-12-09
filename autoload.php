<?php
// Chargement automatique des classes : Provalia\X\Y -> src/X/Y.php
// Ce fichier fonctionne avant ET après la restructuration : inutile de le modifier.
spl_autoload_register(function (string $classe): void {
    $prefixe = 'Provalia\\';
    if (strncmp($classe, $prefixe, strlen($prefixe)) !== 0) {
        return;
    }
    $relatif = str_replace('\\', '/', substr($classe, strlen($prefixe)));
    $fichier = __DIR__ . '/src/' . $relatif . '.php';
    if (is_file($fichier)) {
        require $fichier;
    }
});
