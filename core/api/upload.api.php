<?php

require_once dirname(__FILE__) . "/../../../../core/php/core.inc.php";
require_once dirname(__FILE__) . "/../class/JeedomConnect.class.php";
require_once dirname(__FILE__) . "/../class/apiHelper.class.php";

http_response_code(200);
header('Content-Type: multipart/form-data');

function refuseUpload($code, $message) {
    JCLog::warning('[UPLOAD API] ' . $message);
    http_response_code($code);
    echo json_encode(array('type' => 'EXCEPTION', 'payload' => array('message' => $message)));
    die();
}

/**
 * Name under which an image sent by the app is saved (the app refers to it by that name), null: not an image.
 * The folder is served by the web server: only what is really an image, with the extension of an image.
 */
function getUploadedImageName($file) {
    if (!is_array($file) || !is_string($file['name'] ?? null) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return null;
    // not basename(): it may drop accents, depending on the locale of the server
    $path = str_replace('\\', '/', $file['name']);
    $name = substr($path, strrpos('/' . $path, '/'));
    if ($name === '' || $name[0] === '.' || preg_match('/[\x00-\x1f\x7f]/', $name)) return null;
    if (!preg_match('/\.(jpe?g|png|gif|bmp|webp)$/i', $name)) return null;
    // "x.php.png": some web servers look at every extension
    if (preg_match('/\.(ph(p\d*|ar|tml?|ps|t)|cgi|pl|py|sh|s?html?|asis|htaccess)\./i', $name)) return null;
    $info = @getimagesize($file['tmp_name']);
    $types = array(IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_BMP, IMAGETYPE_WEBP);
    return (is_array($info) && in_array($info[2], $types, true)) ? $name : null;
}

if (user::isBan()) refuseUpload(403, __('Trop de tentatives échouées, adresse IP temporairement bannie', __FILE__));

$apiKey = $_POST['apiKey'] ?? null;
$eqLogic = (is_string($apiKey) && $apiKey !== '') ? eqLogic::byLogicalId($apiKey, 'JeedomConnect') : null;
if (!is_object($eqLogic)) refuseUpload(403, "Can't find eqLogic");
$user = user::byId($eqLogic->getConfiguration('userId'));
if (!$eqLogic->getIsEnable() || !is_object($user) || $user->getEnable() != 1) refuseUpload(403, 'Equipment or user disabled');

$userImgPath = __DIR__ . '/../../../../' . config::byKey('userImgPath',   'JeedomConnect');

// all or nothing: the app shows its error message when the answer isn't a success
$images = array();
foreach ($_FILES as $file) {
    $name = getUploadedImageName($file);
    if ($name === null) refuseUpload(415, 'File refused, not an image (jpg, png, gif, bmp, webp): ' . json_encode($file['name'] ?? null));
    $images[] = array('from' => $file['tmp_name'], 'name' => $name);
}
foreach ($images as $image) {
    JCLog::debug('[UPLOAD API] ' . $eqLogic->getName() . ' sends the image ' . $image['name']);
    move_uploaded_file($image['from'], $userImgPath . $image['name']);
}

echo json_encode(apiHelper::getFiles($userImgPath, true, false));
