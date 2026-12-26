<?php
/** Kleiner WebDAV-Server für tests/run.php (nur über php -S). Datei «kaputt» im Wurzelordner: Uploads kommen halb an. */
if (PHP_SAPI !== 'cli-server') exit;
$root = (string)getenv('DAV_ROOT');
if (($_SERVER['PHP_AUTH_USER'] ?? '') !== 'anna' || ($_SERVER['PHP_AUTH_PW'] ?? '') !== 'app-pw') { http_response_code(401); exit; }
$uri = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path = $root . rawurldecode(substr($uri, strlen('/dav')));
switch ($_SERVER['REQUEST_METHOD']) {
    case 'PROPFIND':
        if (!is_dir($path)) { http_response_code(404); exit; }
        http_response_code(207);
        echo '<?xml version="1.0"?><d:multistatus xmlns:d="DAV:"><d:response><d:href>' . $uri . '</d:href></d:response>';
        foreach (array_diff(scandir($path), ['.', '..']) as $f) {
            echo '<d:response><d:href>' . $uri . rawurlencode($f) . (is_dir("$path/$f") ? '/' : '') . '</d:href><d:propstat><d:prop>'
                . (is_dir("$path/$f") ? '' : '<d:getcontentlength>' . filesize("$path/$f") . '</d:getcontentlength>') . '</d:prop></d:propstat></d:response>';
        }
        echo '</d:multistatus>';
        break;
    case 'MKCOL':
        if (is_dir($path)) http_response_code(405);
        else http_response_code(@mkdir($path) ? 201 : 409);
        break;
    case 'PUT':
        $data = (string)file_get_contents('php://input');
        file_put_contents($path, is_file("$root/kaputt") ? substr($data, 0, intdiv(strlen($data), 2)) : $data);
        http_response_code(201);
        break;
    case 'DELETE':
        http_response_code(@unlink($path) ? 204 : 404);
        break;
    default:
        http_response_code(405);
}
