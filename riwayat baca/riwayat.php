<?php
session_start();
include("config.php");
if (!isset($_SESSION['username'])) {
    header("Location: ../login/login.php");
    exit();
}
$username = $_SESSION['username'];

function bindParams(mysqli_stmt $stmt, string $types, array $values): void {
    $refs = [];
    $refs[] = $types;
    foreach ($values as $k => $v) {
        $refs[] = &$values[$k];
    }
    call_user_func_array([$stmt, 'bind_param'], $refs);
}
$stmt = $conn->prepare("SELECT id FROM user WHERE user_nama = ?");
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();
$user = $result->fetch_assoc();
$user_id = (!empty($user) && !empty($user['id'])) ? intval($user['id']) : 0;
$stmt->close();
$genres = [];
$gStmt = $conn->prepare("SELECT nama FROM genre ORDER BY nama");
if ($gStmt->execute()) {
    $gRes = $gStmt->get_result();
    while ($gRow = $gRes->fetch_assoc()) {
        $genres[] = $gRow['nama'];
    }
}
$gStmt->close();
$sort = $_GET['sort'] ?? 'newest';
$status_filter = $_GET['status'] ?? 'all';
$genre_filter = [];
if (isset($_GET['genre']) && is_array($_GET['genre'])) {
    $genre_filter = array_filter($_GET['genre'], function($val) {
        return !empty($val);
    });
}
$sql = "
SELECT 
    k.id AS komik_id,
    k.judul AS komik_judul, 
    k.pengarang,
    k.gambar,
    k.tipe_gambar,
    k.status,
    (SELECT COUNT(*) FROM chapter WHERE komik_id = k.id) AS total_chapters,
    (SELECT COUNT(DISTINCT rb2.chapter_id) FROM riwayat_baca rb2 WHERE rb2.user_id = ? AND rb2.komik_id = k.id) AS read_chapters,
    (SELECT MAX(rb3.tanggal_baca) FROM riwayat_baca rb3 WHERE rb3.user_id = ? AND rb3.komik_id = k.id) AS tanggal_baca,
    (SELECT c.id FROM riwayat_baca rb4 JOIN chapter c ON rb4.chapter_id = c.id WHERE rb4.user_id = ? AND rb4.komik_id = k.id ORDER BY rb4.tanggal_baca DESC LIMIT 1) AS chapter_id,
    (SELECT c.judul FROM riwayat_baca rb5 JOIN chapter c ON rb5.chapter_id = c.id WHERE rb5.user_id = ? AND rb5.komik_id = k.id ORDER BY rb5.tanggal_baca DESC LIMIT 1) AS chapter_judul,
    (
        SELECT cnext.id
        FROM chapter ccur
        JOIN chapter cnext ON cnext.komik_id = ccur.komik_id
        WHERE ccur.id = (
            SELECT rb6.chapter_id
            FROM riwayat_baca rb6
            WHERE rb6.user_id = ? AND rb6.komik_id = k.id
            ORDER BY rb6.tanggal_baca DESC
            LIMIT 1
        )
        AND (
            cnext.tanggal_rilis > ccur.tanggal_rilis
            OR (cnext.tanggal_rilis = ccur.tanggal_rilis AND cnext.id > ccur.id)
        )
        ORDER BY cnext.tanggal_rilis ASC, cnext.id ASC
        LIMIT 1
    ) AS next_chapter_id
FROM komik k
LEFT JOIN komik_genre kg ON k.id = kg.komik_id 
LEFT JOIN genre g ON kg.genre_id = g.id
WHERE k.id IN (SELECT DISTINCT komik_id FROM riwayat_baca WHERE user_id = ?)
";
if ($status_filter != 'all') {
    $sql .= " AND k.status = '" . $conn->real_escape_string($status_filter) . "'";
}
if (!empty($genre_filter)) {
    $placeholders = implode(',', array_fill(0, count($genre_filter), '?'));
    $sql .= " AND g.nama IN ($placeholders)";
}
$sql .= " GROUP BY k.id";
switch ($sort) {
    case 'oldest':
        $sql .= " ORDER BY tanggal_baca ASC";
        break;
    case 'title_asc':
        $sql .= " ORDER BY k.judul ASC";
        break;
    case 'title_desc':
        $sql .= " ORDER BY k.judul DESC";
        break;
    case 'progress_high':
        $sql .= " ORDER BY (read_chapters / NULLIF(total_chapters, 0)) DESC";
        break;
    case 'progress_low':
        $sql .= " ORDER BY (read_chapters / NULLIF(total_chapters, 0)) ASC";
        break;
    default: 
        $sql .= " ORDER BY tanggal_baca DESC";
        break;
}
$stmt = $conn->prepare($sql);
$params = [$user_id, $user_id, $user_id, $user_id, $user_id, $user_id];
$types = "iiiiii";
if (!empty($genre_filter)) {
    foreach ($genre_filter as $genre) {
        $params[] = $genre;
        $types .= "s";
    }
}
if (!$stmt) {
    die('Query gagal: ' . htmlspecialchars($conn->error));
}
bindParams($stmt, $types, $params);
$stmt->execute();
$riwayat = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Riwayat Baca</title>
    <link rel="stylesheet" href="riwayat.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="../dark-mode.css?v=<?php echo time(); ?>">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="../theme.js?v=<?php echo time(); ?>"></script>
    <script>
        document.documentElement.classList.add('page-loading');
    </script>
    <style>
        #loadingOverlay {
            position: fixed;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(0, 0, 0, 0.45);
            backdrop-filter: blur(6px);
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s ease, visibility 0.2s ease;
        }
        .page-loading #loadingOverlay {
            opacity: 1;
            visibility: visible;
        }
        .page-loading #riwayatContent {
            visibility: hidden;
        }
        .loading-card {
            width: 90%;
            max-width: 420px;
            background: var(--bg-secondary, #ffffff);
            color: var(--text-primary, #2d3748);
            border-radius: 18px;
            padding: 2rem;
            text-align: center;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
        }
        .loading-spinner {
            width: 56px;
            height: 56px;
            border-radius: 999px;
            border: 6px solid rgba(148, 163, 184, 0.35);
            border-top-color: var(--accent-color, #667eea);
            margin: 0 auto 1rem;
            animation: spin 0.9s linear infinite;
        }
        .loading-title {
            font-weight: 800;
            font-size: 1.25rem;
            margin-bottom: 0.35rem;
        }
        .loading-sub {
            color: var(--text-secondary, #4a5568);
            font-weight: 600;
        }
        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        #riwayatModalOverlay {
            position: fixed;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(0, 0, 0, 0.45);
            backdrop-filter: blur(6px);
            z-index: 10000;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s ease, visibility 0.2s ease;
            padding: 16px;
        }
        #riwayatModalOverlay.show {
            opacity: 1;
            visibility: visible;
        }
        .riwayat-modal {
            width: 100%;
            max-width: 460px;
            background: var(--bg-secondary, #ffffff);
            color: var(--text-primary, #2d3748);
            border-radius: 18px;
            padding: 1.4rem 1.4rem 1.1rem;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.25);
        }
        .riwayat-modal-title {
            font-weight: 900;
            font-size: 1.15rem;
            margin: 0 0 0.6rem;
        }
        .riwayat-modal-message {
            margin: 0 0 1.15rem;
            color: var(--text-secondary, #4a5568);
            font-weight: 600;
            white-space: pre-line;
            line-height: 1.45;
        }
        .riwayat-modal-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        .riwayat-modal-btn {
            border: none;
            border-radius: 12px;
            padding: 0.65rem 1rem;
            font-weight: 800;
            cursor: pointer;
        }
        .riwayat-modal-btn-secondary {
            background: rgba(148, 163, 184, 0.25);
            color: var(--text-primary, #2d3748);
        }
        .riwayat-modal-btn-primary {
            background: var(--accent-color, #667eea);
            color: #fff;
        }
    </style>
</head>
<body>
<div id="loadingOverlay" aria-hidden="true">
    <div class="loading-card" role="status" aria-live="polite">
        <div class="loading-spinner"></div>
        <div class="loading-title" id="pageLoadingTitle">Memuat Riwayat...</div>
        <div class="loading-sub" id="pageLoadingSub">Tunggu sesuai koneksi internet Anda</div>
    </div>
</div>
<div id="riwayatModalOverlay" aria-hidden="true">
    <div class="riwayat-modal" role="dialog" aria-modal="true" aria-labelledby="riwayatModalTitle" aria-describedby="riwayatModalMessage">
        <div class="riwayat-modal-title" id="riwayatModalTitle">Konfirmasi</div>
        <p class="riwayat-modal-message" id="riwayatModalMessage">Apakah Anda yakin?</p>
        <div class="riwayat-modal-actions">
            <button type="button" class="riwayat-modal-btn riwayat-modal-btn-secondary" id="riwayatModalCancel">Batal</button>
            <button type="button" class="riwayat-modal-btn riwayat-modal-btn-primary" id="riwayatModalConfirm">OK</button>
        </div>
    </div>
</div>
<div id="riwayatContent">
<div class="navbar">
    <div class="navbar-container">
        <div class="navbar-left">
            <h1><i class="fas fa-history"></i> Riwayat Baca</h1>
        </div>
        <div class="navbar-right">
            <div class="filter-container">
                <button class="filter-btn" onclick="toggleFilter()">
                    <i class="fas fa-filter"></i> Filter
                    <i class="fas fa-chevron-down"></i>
                </button>
                <div class="filter-dropdown" id="filterDropdown">
                    <form method="GET" action="riwayat.php" id="filterForm">
                        <div class="filter-sections-wrapper">
                            <div class="filter-section">
                                <div class="filter-header" data-toggle="sort">
                                    <h3>Urutkan</h3>
                                    <i class="fas fa-chevron-down"></i>
                                </div>
                                <div class="filter-options" id="sortOptions" style="display: none;">
                                    <label class="filter-option">
                                        <input type="radio" name="sort" value="newest" <?= (!isset($_GET['sort']) || $_GET['sort'] == 'newest') ? 'checked' : ''; ?>>
                                        <span>Terbaru Dibaca</span>
                                    </label>
                                    <label class="filter-option">
                                        <input type="radio" name="sort" value="oldest" <?= (isset($_GET['sort']) && $_GET['sort'] == 'oldest') ? 'checked' : ''; ?>>
                                        <span>Terlama Dibaca</span>
                                    </label>
                                    <label class="filter-option">
                                        <input type="radio" name="sort" value="title_asc" <?= (isset($_GET['sort']) && $_GET['sort'] == 'title_asc') ? 'checked' : ''; ?>>
                                        <span>Judul A-Z</span>
                                    </label>
                                    <label class="filter-option">
                                        <input type="radio" name="sort" value="progress_high" <?= (isset($_GET['sort']) && $_GET['sort'] == 'progress_high') ? 'checked' : ''; ?>>
                                        <span>Progress Tertinggi</span>
                                    </label>
                                </div>
                            </div>
                            <div class="filter-section">
                                <div class="filter-header" data-toggle="genre">
                                    <h3><i class="fas fa-tags"></i> Genre</h3>
                                    <i class="fas fa-chevron-down"></i>
                                </div>
                                <div class="filter-options" id="genreOptions" style="display: none;">
                                    <label class="filter-option">
                                        <input type="checkbox" name="genre[]" value="" <?= empty($_GET['genre']) ? 'checked' : '' ?>>
                                        <span>Semua Genre</span>
                                    </label>
                                    <?php foreach ($genres as $g): ?>
                                        <label class="filter-option">
                                            <input type="checkbox" name="genre[]" value="<?= htmlspecialchars($g) ?>" 
                                                   <?= (isset($_GET['genre']) && in_array($g, (array)$_GET['genre'])) ? 'checked' : '' ?>>
                                            <span><?= htmlspecialchars($g) ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <div class="filter-section">
                                <div class="filter-header" data-toggle="status">
                                    <h3>Status</h3>
                                    <i class="fas fa-chevron-down"></i>
                                </div>
                                <div class="filter-options" id="statusOptions" style="display: none;">
                                    <label class="filter-option">
                                        <input type="radio" name="status" value="all" <?= (!isset($_GET['status']) || $_GET['status'] == 'all') ? 'checked' : ''; ?>>
                                        <span>Semua Status</span>
                                    </label>
                                    <label class="filter-option">
                                        <input type="radio" name="status" value="ongoing" <?= (isset($_GET['status']) && $_GET['status'] == 'ongoing') ? 'checked' : ''; ?>>
                                        <span>Ongoing</span>
                                    </label>
                                    <label class="filter-option">
                                        <input type="radio" name="status" value="completed" <?= (isset($_GET['status']) && $_GET['status'] == 'completed') ? 'checked' : ''; ?>>
                                        <span>Completed</span>
                                    </label>
                                    <label class="filter-option">
                                        <input type="radio" name="status" value="hiatus" <?= (isset($_GET['status']) && $_GET['status'] == 'hiatus') ? 'checked' : ''; ?>>
                                        <span>Hiatus</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                        <div class="filter-actions">
                            <button type="button" class="btn-reset" onclick="resetFilter()">Reset</button>
                            <button type="submit" class="btn-apply">Terapkan</button>
                        </div>
                    </form>
                </div>
            </div>
            <a href="../setting.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Kembali
            </a>
        </div>
    </div>
</div>
<div class="history-container">
    <div class="history-grid">
        <?php if ($riwayat->num_rows > 0): ?>
            <?php while ($row = $riwayat->fetch_assoc()): 
                $progress = ($row['total_chapters'] > 0) ? round(($row['read_chapters'] / $row['total_chapters']) * 100) : 0;
                $resume_chapter_id = !empty($row['next_chapter_id']) ? (int)$row['next_chapter_id'] : (int)$row['chapter_id'];
            ?>
                <div class="history-card" style="cursor: pointer;" onclick="window.location.href='../chapter/chapter.php?id=<?= $resume_chapter_id; ?>'">
                    <div class="card-header">
                        <img src="data:<?= htmlspecialchars($row['tipe_gambar']); ?>;base64,<?= htmlspecialchars($row['gambar']); ?>" 
                             alt="<?= htmlspecialchars($row['komik_judul']); ?>"
                             class="komik-cover">
                        <span class="status-badge <?= strtolower($row['status']) ?>">
                            <?= htmlspecialchars($row['status']); ?>
                        </span>
                    </div>
                    <div class="card-body">
                        <h3 class="komik-title"><?= htmlspecialchars($row['komik_judul']); ?></h3>
                        <p class="komik-author"><?= htmlspecialchars($row['pengarang']); ?></p>
                        <div class="progress-container">
                            <div class="progress-bar">
                                <div class="progress-fill" style="width: <?= $progress ?>%"></div>
                            </div>
                            <span class="progress-text"><?= $row['read_chapters'] ?>/<?= $row['total_chapters'] ?></span>
                            <span class="progress-percentage"><?= $progress ?>%</span>
                        </div>
                        <p class="last-read">Terakhir dibaca: <?php
                            $date = new DateTime($row['tanggal_baca']);
                            $bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
                            echo $date->format('j') . ' ' . $bulan[$date->format('n') - 1] . ' ' . $date->format('Y');
                        ?></p>
                        <div class="card-actions">
                            <button class="btn btn-delete" onclick="deleteHistory(event, <?= $row['komik_id'] ?>, this)">
                                <i class="fas fa-trash"></i> Hapus
                            </button>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div class="no-history">
                <i class="fas fa-book-open"></i>
                <p>Belum ada riwayat baca.</p>
                <a href="../dashboard.php" class="btn btn-primary">Jelajahi Komik</a>
            </div>
        <?php endif; ?>
    </div>
</div>
<script>
    function revealRiwayatPage() {
        document.documentElement.classList.remove('page-loading');
    }
    window.addEventListener('load', revealRiwayatPage);
    window.addEventListener('pageshow', revealRiwayatPage);
</script>
<script>
function toggleFilter() {
    const dropdown = document.getElementById('filterDropdown');
    dropdown.classList.toggle('show');
}
function showPageLoading(title, subTitle) {
    try {
        const t = document.getElementById('pageLoadingTitle');
        const s = document.getElementById('pageLoadingSub');
        if (t && title) t.textContent = title;
        if (s && subTitle) s.textContent = subTitle;
    } catch (e) {
    }
    document.documentElement.classList.add('page-loading');
}
function hidePageLoading() {
    document.documentElement.classList.remove('page-loading');
}
function openRiwayatModal(opts) {
    const overlay = document.getElementById('riwayatModalOverlay');
    const titleEl = document.getElementById('riwayatModalTitle');
    const msgEl = document.getElementById('riwayatModalMessage');
    const btnCancel = document.getElementById('riwayatModalCancel');
    const btnConfirm = document.getElementById('riwayatModalConfirm');
    if (!overlay || !titleEl || !msgEl || !btnCancel || !btnConfirm) return;
    const title = (opts && opts.title) ? String(opts.title) : 'Konfirmasi';
    const message = (opts && opts.message) ? String(opts.message) : '';
    const confirmText = (opts && opts.confirmText) ? String(opts.confirmText) : 'OK';
    const cancelText = (opts && opts.cancelText) ? String(opts.cancelText) : 'Batal';
    const showCancel = !!(opts && opts.showCancel);
    const onConfirm = (opts && typeof opts.onConfirm === 'function') ? opts.onConfirm : null;
    const onCancel = (opts && typeof opts.onCancel === 'function') ? opts.onCancel : null;
    titleEl.textContent = title;
    msgEl.textContent = message;
    btnConfirm.textContent = confirmText;
    btnCancel.textContent = cancelText;
    btnCancel.style.display = showCancel ? '' : 'none';
    function close() {
        overlay.classList.remove('show');
        overlay.setAttribute('aria-hidden', 'true');
        btnConfirm.onclick = null;
        btnCancel.onclick = null;
        overlay.onclick = null;
        document.removeEventListener('keydown', onKeydown);
    }
    function onKeydown(e) {
        if (e.key === 'Escape') close();
    }
    btnConfirm.onclick = function () {
        close();
        if (onConfirm) onConfirm();
    };
    btnCancel.onclick = function () {
        close();
        if (onCancel) onCancel();
    };
    overlay.onclick = function (e) {
        if (e.target === overlay) {
            close();
            if (onCancel) onCancel();
        }
    };
    document.addEventListener('keydown', onKeydown);
    overlay.classList.add('show');
    overlay.setAttribute('aria-hidden', 'false');
}
document.addEventListener('DOMContentLoaded', function() {
    const headers = document.querySelectorAll('.filter-header');
    headers.forEach(header => {
        header.addEventListener('click', function() {
            const toggle = this.getAttribute('data-toggle');
            const optionsDiv = document.getElementById(toggle + 'Options');
            const chevron = this.querySelector('.fa-chevron-down');
            if (optionsDiv.style.display === 'none' || optionsDiv.style.display === '') {
                optionsDiv.style.display = 'block';
                chevron.style.transform = 'rotate(180deg)';
            } else {
                optionsDiv.style.display = 'none';
                chevron.style.transform = 'rotate(0deg)';
            }
        });
    });
    const genreCheckboxes = document.querySelectorAll('input[name="genre[]"]');
    const allGenreCheckbox = genreCheckboxes[0]; 
    if (allGenreCheckbox) {
        allGenreCheckbox.addEventListener('change', function() {
            if (this.checked) {
                genreCheckboxes.forEach((cb, index) => {
                    if (index > 0) cb.checked = false;
                });
            }
        });
        genreCheckboxes.forEach((cb, index) => {
            if (index > 0) {
                cb.addEventListener('change', function() {
                    if (this.checked) {
                        allGenreCheckbox.checked = false;
                    }
                    const anyChecked = Array.from(genreCheckboxes).slice(1).some(c => c.checked);
                    if (!anyChecked) {
                        allGenreCheckbox.checked = true;
                    }
                });
            }
        });
    }
});
document.addEventListener('click', function(event) {
    const filterContainer = document.querySelector('.filter-container');
    if (!filterContainer.contains(event.target)) {
        document.getElementById('filterDropdown').classList.remove('show');
    }
});
function resetFilter() {
    showPageLoading('Memuat Riwayat...', 'Tunggu sesuai koneksi internet Anda');
    window.location.href = 'riwayat.php';
}
function deleteHistory(event, komikId, btnEl) {
    if (event) event.stopPropagation();
    const btn = btnEl || (event && event.currentTarget ? event.currentTarget : null);
    const card = btn ? btn.closest('.history-card') : null;
    const grid = document.querySelector('.history-grid');
    openRiwayatModal({
        title: 'Hapus Riwayat',
        message: 'Apakah Anda yakin ingin menghapus riwayat baca komik ini?',
        confirmText: 'Hapus',
        cancelText: 'Batal',
        showCancel: true,
        onConfirm: function () {
            showPageLoading('Menghapus Riwayat...', 'Tunggu sesuai koneksi internet Anda');
            function doDeleteRequest() {
                fetch('riwayat_action.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'action=delete&komik_id=' + encodeURIComponent(komikId)
                })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {
                    if (data && data.success) {
                        if (card) card.remove();
                        if (grid && grid.querySelectorAll('.history-card').length === 0) {
                            grid.innerHTML = '<div class="no-history">'
                                + '<i class="fas fa-book-open"></i>'
                                + '<p>Belum ada riwayat baca.</p>'
                                + '<a href="../dashboard.php" class="btn btn-primary">Jelajahi Komik</a>'
                                + '</div>';
                        }
                        hidePageLoading();
                        return;
                    }
                    hidePageLoading();
                    openRiwayatModal({
                        title: 'Gagal',
                        message: 'Gagal menghapus riwayat.' + (data && data.message ? ('\n' + data.message) : ''),
                        confirmText: 'OK',
                        showCancel: false
                    });
                })
                .catch(function () {
                    hidePageLoading();
                    openRiwayatModal({
                        title: 'Gagal',
                        message: 'Terjadi kesalahan jaringan. Silakan coba lagi.',
                        confirmText: 'OK',
                        showCancel: false
                    });
                });
            }
            requestAnimationFrame(function () {
                requestAnimationFrame(function () {
                    doDeleteRequest();
                });
            });
        }
    });
}
(function bindFilterLoading() {
    const form = document.getElementById('filterForm');
    if (!form) return;
    form.addEventListener('submit', function () {
        showPageLoading('Mencari Riwayat...', 'Tunggu sesuai koneksi internet Anda');
    });
})();
</script>
</div>
</body>
</html>
