<?php
/**
 * Grundkonfiguration (im Repository). Lokale Werte stehen in data/config.php –
 * diese Datei wird beim ersten Aufruf automatisch mit einem zufälligen
 * Setup-Schlüssel angelegt und bei Deployments nie überschrieben.
 * Alles Weitere (SMTP, Mail, Personen, Lohn …) wird in der App eingestellt.
 */
$defaults = [
    'base_url'  => '',          // leer = wird bei der Ersteinrichtung erkannt
    'setup_key' => '',
    'timezone'  => 'Europe/Zurich',
    'public_dir' => 'public',   // Ordner des Dokumentstamms (recovery.php trägt ihn ein)
];

$local = DATA_DIR . '/config.php';
if (!is_file($local)) {
    if (!is_dir(dirname($local))) @mkdir(dirname($local), 0750, true);
    $key = bin2hex(random_bytes(8));
    @file_put_contents($local, "<?php\n// Lokale Konfiguration – nicht im Repository.\nreturn [\n"
        . "    // Einmaliger Schlüssel für die Ersteinrichtung:\n"
        . "    'setup_key' => '$key',\n"
        . "    // 'base_url' => 'https://lohn.example.ch',\n"
        . "];\n");
}
$cfg = is_file($local) ? (require $local) : [];
return array_merge($defaults, is_array($cfg) ? $cfg : []);
