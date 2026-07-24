<?php
session_start();
include(__DIR__ . '/../config.php');
header('Content-Type: application/json; charset=utf-8');
if (!isset($_SESSION['username'])) {
    echo json_encode(['error' => 'not_authenticated']);
    exit();
}
$username = $_SESSION['username'];
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
if ($action === 'list') {
    $limit = max(1, min(100, intval($_GET['limit'] ?? 12)));
    $offset = max(0, intval($_GET['offset'] ?? 0));
    $sort = ($_GET['sort'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
    $search = $conn->real_escape_string($_GET['search'] ?? '');
    $dateStart = $_GET['dateStart'] ?? null;
    $dateEnd = $_GET['dateEnd'] ?? null;
    $stmt = $conn->prepare("SELECT id FROM user WHERE user_nama = ?");
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $res = $stmt->get_result();
    $user = $res->fetch_assoc();
    $user_id = (!empty($user) && !empty($user['id'])) ? intval($user['id']) : 0;
    $stmt->close();
    if ($user_id === 0) {
        echo json_encode(['error' => 'user_not_found']);
        exit();
    }
    $where = ["rb.user_id = " . intval($user_id)];
    if ($search !== '') {
        $s = $conn->real_escape_string($search);
        $where[] = "(k.judul LIKE '%$s%' OR c.judul LIKE '%$s%')";
    }
    if ($dateStart) $where[] = "rb.tanggal_baca >= '" . $conn->real_escape_string($dateStart) . " 00:00:00'";
    if ($dateEnd) $where[] = "rb.tanggal_baca <= '" . $conn->real_escape_string($dateEnd) . " 23:59:59'";
    $whereSQL = 'WHERE ' . implode(' AND ', $where);
        $query = "SELECT rb.id, rb.tanggal_baca, k.judul AS komik_judul, c.judul AS chapter_judul, c.id AS chapter_id, k.id AS komik_id,
                (
                        SELECT cnext.id
                        FROM chapter cnext
                        WHERE cnext.komik_id = k.id
                            AND (
                                cnext.tanggal_rilis > c.tanggal_rilis
                                OR (cnext.tanggal_rilis = c.tanggal_rilis AND cnext.id > c.id)
                            )
                        ORDER BY cnext.tanggal_rilis ASC, cnext.id ASC
                        LIMIT 1
                ) AS next_chapter_id,
                COALESCE((
                        SELECT cnext2.id
                        FROM chapter cnext2
                        WHERE cnext2.komik_id = k.id
                            AND (
                                cnext2.tanggal_rilis > c.tanggal_rilis
                                OR (cnext2.tanggal_rilis = c.tanggal_rilis AND cnext2.id > c.id)
                            )
                        ORDER BY cnext2.tanggal_rilis ASC, cnext2.id ASC
                        LIMIT 1
                ), c.id) AS resume_chapter_id
        FROM riwayat_baca rb
        JOIN komik k ON rb.komik_id = k.id
        JOIN chapter c ON rb.chapter_id = c.id
        $whereSQL
        ORDER BY rb.tanggal_baca $sort
        LIMIT $limit OFFSET $offset";
    $r = $conn->query($query);
    if (!$r) {
        echo json_encode(['error' => 'db', 'message' => $conn->error]);
        exit();
    }
    $items = [];
    while ($row = $r->fetch_assoc()) {
        $items[] = $row;
    }
    echo json_encode(['items' => $items]);
    exit();
}
if ($action === 'delete') {
    if (function_exists('is_guest') && is_guest()) {
        echo json_encode(['success' => true]);
        exit();
    }
    $id = intval($_POST['id'] ?? 0);
    $komik_id = intval($_POST['komik_id'] ?? 0);
    if ($komik_id) {
        $stmt = $conn->prepare("DELETE rb FROM riwayat_baca rb JOIN user u ON rb.user_id = u.id WHERE rb.komik_id = ? AND u.user_nama = ?");
        $stmt->bind_param('is', $komik_id, $username);
        if ($stmt->execute()) echo json_encode(['success' => true]); else echo json_encode(['error' => 'db']);
        $stmt->close();
        exit();
    } elseif ($id) {
        $stmt = $conn->prepare("DELETE rb FROM riwayat_baca rb JOIN user u ON rb.user_id = u.id WHERE rb.id = ? AND u.user_nama = ?");
        $stmt->bind_param('is', $id, $username);
        if ($stmt->execute()) echo json_encode(['success' => true]); else echo json_encode(['error' => 'db']);
        $stmt->close();
        exit();
    } else {
        echo json_encode(['error' => 'invalid_id']); 
        exit();
    }
}
if ($action === 'clear') {
    if (function_exists('is_guest') && is_guest()) {
        echo json_encode(['success' => true]);
        exit();
    }
    $stmt = $conn->prepare("DELETE rb FROM riwayat_baca rb JOIN user u ON rb.user_id = u.id WHERE u.user_nama = ?");
    $stmt->bind_param('s', $username);
    if ($stmt->execute()) echo json_encode(['success' => true]); else echo json_encode(['error' => 'db']);
    $stmt->close();
    exit();
}
echo json_encode(['error' => 'unknown_action']);
