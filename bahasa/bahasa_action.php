<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['username'])) {
	echo json_encode(['success' => false, 'error' => 'not_authenticated']);
	exit();
}

$lang = strtolower(trim($_POST['lang'] ?? ''));
if (!in_array($lang, ['id', 'en'], true)) {
	echo json_encode(['success' => false, 'error' => 'invalid_lang']);
	exit();
}

$_SESSION['lang'] = $lang;
echo json_encode(['success' => true, 'lang' => $lang]);
