<?php

require __DIR__ . '/bootstrap.php';

date_default_timezone_set('UTC');

ini_set('max_execution_time', 600);
ini_set('display_errors', 0);
error_reporting(1);

set_time_limit(600);

$root = dirname(__FILE__);

@include $root . '/storage/configuration/user_setup.php';
require_once $root . '/app/koken/Shutter/Shutter.php';
require_once $root . '/app/koken/Utils/KokenAPI.php';
require $root . '/app/application/libraries/phpzip/autoload.php';

if (!defined('LOOPBACK_HOST_HEADER')) {
    define('LOOPBACK_HOST_HEADER', false);
}

Shutter::enable();
Shutter::hook('image.boot');

if (isset($_GET['path'])) {
    $path = $_GET['path'];
} else if (isset($_SERVER['QUERY_STRING'])) {
    $path = urldecode($_SERVER['QUERY_STRING']);
} else if (isset($_SERVER['PATH_INFO'])) {
    $path = $_SERVER['PATH_INFO'];
} else if (isset($_SERVER['REQUEST_URI'])) {
    $path = preg_replace('/.*\/a.php/', '', $_SERVER['REQUEST_URI']);
}

$ds = DIRECTORY_SEPARATOR;

// Only /NNN/NNN/<timestamp>/<file>.zip is valid. The file part may not contain
// a slash or start with a dot, so the path cannot climb out of the albums cache.
preg_match('/^\/([0-9]{3}\/[0-9]{3})\/[0-9]+\/(?!\.)[^\/\\\\]+\.zip\z/', (string) $path, $matches);

if (empty($matches)) {
    // Bad request
    header('HTTP/1.1 403 Forbidden');
    exit;
}

$id = (int)str_replace('/', '', $matches[1]);

$KokenAPI = new KokenAPI;
$result = $KokenAPI->get('/albums/' . $id . '/content/limit:500');

// The API call above uses the site's own key and so sees private albums.
// Never zip one: this endpoint has no login, and album IDs are sequential.
if (
    !isset($result['album']) ||
    $result['album']['album_type'] === 'set' ||
    $result['album']['visibility']['raw'] === 'private'
) {
    header('HTTP/1.1 403 Forbidden');
    exit;
}

// An unlisted album is zipped only for its share link, whose download link
// ends in -<internal id>.zip (koken:album_download). The ID alone is not enough.
if ($result['album']['visibility']['raw'] === 'unlisted') {
    $suffix = '-' . ($result['album']['internal_id'] ?? '') . '.zip';

    if (empty($result['album']['internal_id']) || !hash_equals($suffix, substr(basename($path), -strlen($suffix)))) {
        header('HTTP/1.1 403 Forbidden');
        exit;
    }
}

$albums_cache = realpath($root . '/storage/cache/albums');
$cached = $albums_cache ? realpath($albums_cache . $path) : false;

// File exists, but rewites not supported. Served only once the album checks above pass.
if ($cached && str_starts_with($cached, $albums_cache . $ds) && is_file($cached)) {
    $file = $cached;

    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($file) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($file));

    $disabled_functions = explode(',', ini_get('disable_functions'));

    if (is_callable('readfile') && !in_array('readfile', $disabled_functions)) {
        readfile($file);
        exit;
    } else {
        die(file_get_contents($file));
    }
}

$visibility_values = array('public', 'unlisted', 'private');
$album_visibility = array_search($result['album']['visibility']['raw'], $visibility_values);

$ts = $result['album']['modified_on']['timestamp'];
$album_cache_key = 'albums/' . $matches[1];
$cache_key = $album_cache_key . '/' . $ts . '/' . basename($path);

Shutter::clear_cache($album_cache_key);

$zip = new \PHPZip\Zip\File\Zip();

// Create an empty file
Shutter::write_cache($cache_key, '');
$zip->setZipFile($root . '/storage/cache/' . $cache_key);

foreach ($result['content'] as $content) {
    $md = $content['max_download']['raw'];
    $visibility = array_search($content['visibility']['raw'], $visibility_values);

    if ($md !== 'none' && $visibility <= $album_visibility) {
        if ($md === 'original') {
            $url = $root . $content['original']['relative_url'];
        } else {
            $url = $content['presets'][$md]['url'];
            $relative_url = preg_replace('/.+?(?=\/storage\/cache\/images\/)/', $root, $url);

            if (file_exists($relative_url)) {
                $url = $relative_url;
            }
        }

        $file = false;
        for ($i = 1; $i <= 10; $i++) {
            $file = file_get_contents($url);

            if ($file) {
                break;
            } else {
                sleep(1);
            }
        }

        if ($file) {
            $zip->addFile($file, $content['filename']);
        }
    }
}

if ($zip->getArchiveSize() !== 0) {
    $zip->sendZip(basename($path));
} else {
    Shutter::clear_cache($album_cache_key);
}
