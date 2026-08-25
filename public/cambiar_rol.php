<?php
session_start();
require_once '../config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: dashboard.php');
    exit;
}

$rolId = (int)($_POST['rol_id'] ?? 0);
$returnRaw = (string)($_POST['return'] ?? '');

$defaultReturn = 'dashboard.php';
$returnPath = $returnRaw !== '' ? (string)strtok($returnRaw, '?') : '';
$returnBase = $returnPath !== '' ? basename($returnPath) : '';
$returnQuery = '';
if ($returnRaw !== '' && strpos($returnRaw, '?') !== false) {
    $returnQuery = (string)substr($returnRaw, strpos($returnRaw, '?') + 1);
}

if ($returnBase === '' || !preg_match('/^[a-zA-Z0-9_-]+\.php$/', $returnBase)) {
    $returnBase = $defaultReturn;
    $returnQuery = '';
}

try {
    $db = getDatabaseConnection();
    ensureUsuarioRolesSchema($db);
    $rolesDisponibles = actGetUserRoleIds($db, (int)$_SESSION['user_id']);

    if ($rolId > 0 && in_array($rolId, $rolesDisponibles, true)) {
        $_SESSION['rol_activo'] = $rolId;
        $_SESSION['id_rol'] = $rolId;
        $_SESSION['rol'] = actGetRoleLabel($rolId);
    }
} catch (Throwable $e) {
}

$roleNow = (int)($_SESSION['id_rol'] ?? 0);
if (in_array($roleNow, [4, 5], true) && $returnBase === 'dashboard.php') {
    $returnBase = 'portal.php';
    $returnQuery = '';
}
if (!in_array($roleNow, [4, 5], true) && $returnBase === 'portal.php') {
    $returnBase = 'dashboard.php';
    $returnQuery = '';
}

$redirect = $returnBase;
if ($returnQuery !== '') {
    $redirect .= '?' . $returnQuery;
}

header('Location: ' . $redirect);
exit;
