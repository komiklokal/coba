<?php
include("config.php");
if (!isset($_SESSION['username']) || $_SESSION['username'] === '') {
    http_response_code(401);
    echo "SESSION_EXPIRED";
    exit;
}
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $comic_id = isset($_POST['comic_id']) ? (int)$_POST['comic_id'] : 0;
    $judul = isset($_POST['judul']) ? trim((string)$_POST['judul']) : '';
    if ($comic_id <= 0 || $judul === '') {
        http_response_code(400);
        echo "Data tidak valid.";
        exit;
    }
    $username = (string)$_SESSION['username'];
    $stmt_own = $conn->prepare("SELECT id FROM komik WHERE id = ? AND (user_nama = ? OR pengarang = ?) LIMIT 1");
    if (!$stmt_own) {
        http_response_code(500);
        echo "Terjadi kesalahan server.";
        exit;
    }
    $stmt_own->bind_param("iss", $comic_id, $username, $username);
    $stmt_own->execute();
    $res_own = $stmt_own->get_result();
    $is_owner = $res_own && $res_own->num_rows > 0;
    $stmt_own->close();
    if (!$is_owner) {
        http_response_code(403);
        echo "Komik tidak ditemukan atau bukan milik Anda.";
        exit;
    }
    $conflicts = [];
    $duplicateImageNumbers = [];
    $formatIndoNumberList = function(array $numbers): string {
        $numbers = array_values($numbers);
        $count = count($numbers);
        if ($count === 0) return '';
        if ($count === 1) return (string)$numbers[0];
        if ($count === 2) return $numbers[0] . ' dan ' . $numbers[1];
        $last = array_pop($numbers);
        return implode(', ', $numbers) . ', dan ' . $last;
    };

    $max_image_size = 500 * 1024; // 500KB
    if (isset($_FILES['images']) && isset($_FILES['images']['name']) && is_array($_FILES['images']['name'])) {
        $images = $_FILES['images'];
        $oversize = [];
        $total = count($images['name']);
        for ($i = 0; $i < $total; $i++) {
            if (!isset($images['error'][$i]) || $images['error'][$i] !== 0) {
                continue;
            }
            if ((int)($images['size'][$i] ?? 0) > $max_image_size) {
                $oversize[] = $i + 1;
            }
        }
        if (!empty($oversize)) {
            $uniqueNums = array_values(array_unique($oversize));
            sort($uniqueNums);
            http_response_code(413);
            echo 'Ukuran gambar terlalu besar (maks 500KB) pada hal: ' . $formatIndoNumberList($uniqueNums) . '.';
            exit;
        }
    }
    $stmt_title_dup = $conn->prepare("SELECT 1 FROM chapter WHERE judul = ? AND komik_id != ? LIMIT 1");
    if ($stmt_title_dup) {
        $stmt_title_dup->bind_param("si", $judul, $comic_id);
        if ($stmt_title_dup->execute()) {
            $stmt_title_dup->store_result();
            if ($stmt_title_dup->num_rows > 0) {
                $conflicts[] = 'Judul chapter sama dengan komik lain.';
            }
        }
        $stmt_title_dup->close();
    }
    if (isset($_FILES['images']) && isset($_FILES['images']['name']) && is_array($_FILES['images']['name'])) {
        $images = $_FILES['images'];
        $stmt_img_dup = $conn->prepare("SELECT 1 FROM chapter_images WHERE gambar = ? LIMIT 1");
        if ($stmt_img_dup) {
            for ($i = 0; $i < count($images['name']); $i++) {
                if (!isset($images['error'][$i]) || $images['error'][$i] !== 0) {
                    continue;
                }
                if ((int)($images['size'][$i] ?? 0) > $max_image_size) {
                    continue;
                }
                $image_tmp = $images['tmp_name'][$i] ?? '';
                if ($image_tmp === '' || !is_uploaded_file($image_tmp)) {
                    continue;
                }
                $gambar_content = file_get_contents($image_tmp);
                if ($gambar_content === false || $gambar_content === '') {
                    continue;
                }
                $null = NULL;
                $stmt_img_dup->bind_param("b", $null);
                $stmt_img_dup->send_long_data(0, $gambar_content);
                if ($stmt_img_dup->execute()) {
                    $stmt_img_dup->store_result();
                    if ($stmt_img_dup->num_rows > 0) {
                        $duplicateImageNumbers[] = $i + 1;
                    }
                }
            }
            $stmt_img_dup->close();
        }
    }
    if (!empty($duplicateImageNumbers)) {
        $uniqueNums = array_values(array_unique($duplicateImageNumbers));
        sort($uniqueNums);
        $conflicts[] = 'Gambar yang sama pada hal: ' . $formatIndoNumberList($uniqueNums) . '.';
    }
    if (!empty($conflicts)) {
        http_response_code(409);
        echo implode("\n", $conflicts);
        exit;
    }
    $cover_content = "";
    $tipe_cover = "";
    $stmt = $conn->prepare("INSERT INTO chapter (komik_id, judul, cover, tipe_cover) VALUES (?, ?, ?, ?)");
    if (!$stmt) {
        die("Prepare failed: " . $conn->error);
    }
    $stmt->bind_param("isss", $comic_id, $judul, $cover_content, $tipe_cover);
    if (!$stmt->execute()) {
        die("Error inserting chapter: " . $stmt->error);
    }
    $chapter_id = $conn->insert_id;
    $stmt->close();
    if (isset($_FILES['images']) && count($_FILES['images']['name']) > 0) {
        $images = $_FILES['images'];
        $urutan = 1;
        for ($i = 0; $i < count($images['name']); $i++) {
            if ($images['error'][$i] === 0) {
                if ((int)($images['size'][$i] ?? 0) > $max_image_size) {
                    continue;
                }
                $image_tmp = $images['tmp_name'][$i];
                $tipe_gambar = $images['type'][$i];
                $gambar_content = file_get_contents($image_tmp);
                $stmt_img = $conn->prepare("INSERT INTO chapter_images (chapter_id, gambar, tipe_gambar, urutan) VALUES (?, ?, ?, ?)");
                if (!$stmt_img) {
                    echo "Prepare failed untuk image ke-" . ($i + 1) . ": " . $conn->error . "<br>";
                    continue;
                }
                $stmt_img->bind_param("issi", $chapter_id, $gambar_content, $tipe_gambar, $urutan);
                if (!$stmt_img->execute()) {
                    echo "Error inserting image ke-" . ($i + 1) . ": " . $stmt_img->error . "<br>";
                }
                $stmt_img->close();
                $urutan++;
            }
            else {
                echo "Terjadi kesalahan saat mengupload image ke-" . ($i + 1) . ".<br>";
            }
        }
    }
    echo "Chapter dan halaman chapter berhasil diunggah!";
    $conn->close();
}
else {
    echo "Invalid request method.";
}
?>
