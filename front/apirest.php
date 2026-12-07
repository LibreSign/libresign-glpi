<?php

use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

include ("../../../inc/includes.php");

include_once(Plugin::getPhpDir('libresign')."/inc/apiclient.class.php");
include_once(Plugin::getPhpDir('libresign')."/inc/config.class.php");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    throw new MethodNotAllowedHttpException(['POST'], 'Only POST requests are allowed.');
}
if (!isset($_POST['uuid']) || !isset($_FILES['file']['name'])) {
    throw new BadRequestHttpException('Missing callback payload.');
}

$config = new PluginLibresignConfig();
if (!$config->getFromDB(1)) {
    throw new RuntimeException('Plugin configuration not found.');
}

$providedToken = $_GET['token'] ?? '';
$expectedToken = $config->fields['callback_token'] ?? '';
if ($expectedToken === '' || !hash_equals($expectedToken, $providedToken)) {
    throw new AccessDeniedHttpException('Invalid callback token.');
}
if (
    ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    || strtolower(pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION)) !== 'pdf'
) {
    throw new BadRequestHttpException('The callback file must be a valid PDF upload.');
}

$apiclient = new LibresignAPIClient([
    'upload_url' => 1
]);
$apiclient->initApi();

$apiclient->saveSignedFile($_POST['uuid']);
