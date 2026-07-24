<?php
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdnjs.cloudflare.com; style-src 'self' 'unsafe-inline' https://cdnjs.cloudflare.com; font-src 'self' https://cdnjs.cloudflare.com data:; img-src 'self' data:;");
header("X-Frame-Options: DENY");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");

ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_secure', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? '1' : '0');
ini_set('session.use_strict_mode', '1');
session_start();
include("config.php");

if (empty($_SESSION['csrf_get_token']) || !is_string($_SESSION['csrf_get_token'])) {
    $_SESSION['csrf_get_token'] = bin2hex(random_bytes(32));
}
$csrfGetToken = $_SESSION['csrf_get_token'];
$hasQueryParams = !empty($_GET);
$isValidGetCsrf = true;
if ($hasQueryParams) {
    $submittedGetCsrf = isset($_GET['csrf_token']) ? (string)$_GET['csrf_token'] : '';
    $isValidGetCsrf = $submittedGetCsrf !== '' && hash_equals($csrfGetToken, $submittedGetCsrf);
}

$logSuspiciousSearch = static function (string $reason, array $context = []): void {
    $payload = [
        'time' => date('c'),
        'reason' => $reason,
        'context' => $context,
    ];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $json = '{"time":"' . date('c') . '","reason":"' . addslashes($reason) . '"}';
    }
    error_log('[SECURITY][daftarkomik_search] ' . $json);
};

$isSearchRequest = isset($_GET['search']) || isset($_GET['genre']) || isset($_GET['status']) || isset($_GET['rating']) || isset($_GET['sort']);
if ($isSearchRequest) {
    $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $forwarded = explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']);
        $candidateIp = trim((string)($forwarded[0] ?? ''));
        if ($candidateIp !== '') {
            $clientIp = $candidateIp;
        }
    }

    $rateLimitWindowSeconds = 60;
    $rateLimitMaxRequests = 60;
    $now = time();
    $bucketKey = hash('sha256', $clientIp);
    $warningThreshold = (int)floor($rateLimitMaxRequests * 0.8);
    $requestsInWindow = 0;
    $handledByRedis = false;

    if (class_exists('Redis')) {
        try {
            $redisHost = getenv('REDIS_HOST') ?: '127.0.0.1';
            $redisPort = (int)(getenv('REDIS_PORT') ?: 6379);
            $redisAuth = getenv('REDIS_PASSWORD') ?: '';
            $redis = new Redis();
            if (@$redis->connect($redisHost, $redisPort, 0.5)) {
                if ($redisAuth !== '') {
                    @$redis->auth($redisAuth);
                }
                $redisKey = 'rate_limit:daftarkomik_search:' . $bucketKey;
                $warnKey = $redisKey . ':warn';
                $requestsInWindow = (int)$redis->incr($redisKey);
                if ($requestsInWindow === 1) {
                    $redis->expire($redisKey, $rateLimitWindowSeconds);
                }

                if ($requestsInWindow >= $warningThreshold) {
                    $warnSet = $redis->set($warnKey, (string)$now, ['nx', 'ex' => $rateLimitWindowSeconds]);
                    if ($warnSet) {
                        $logSuspiciousSearch('high_frequency_warning', [
                            'ip' => $clientIp,
                            'requests_in_window' => $requestsInWindow,
                            'window_seconds' => $rateLimitWindowSeconds,
                            'threshold' => $warningThreshold,
                            'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                        ]);
                    }
                }

                if ($requestsInWindow > $rateLimitMaxRequests) {
                    $logSuspiciousSearch('rate_limit_exceeded', [
                        'ip' => $clientIp,
                        'requests_in_window' => $requestsInWindow,
                        'window_seconds' => $rateLimitWindowSeconds,
                        'max_requests' => $rateLimitMaxRequests,
                        'backend' => 'redis',
                        'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
                    ]);
                    header('HTTP/1.1 429 Too Many Requests');
                    header('Retry-After: 60');
                    exit('Terlalu banyak request pencarian. Coba lagi dalam 1 menit.');
                }

                $handledByRedis = true;
            }
        } catch (Throwable $e) {
            $handledByRedis = false;
        }
    }

    if (!$handledByRedis) {
        if (!isset($_SESSION['search_rate_limit'])) {
            $_SESSION['search_rate_limit'] = [];
        }
        if (!isset($_SESSION['search_rate_limit'][$bucketKey])) {
            $_SESSION['search_rate_limit'][$bucketKey] = [];
        }
        $_SESSION['search_rate_limit'][$bucketKey] = array_filter($_SESSION['search_rate_limit'][$bucketKey], function($ts) use ($now, $rateLimitWindowSeconds) {
            return is_int($ts) && ($now - $ts) < $rateLimitWindowSeconds;
        });
        $_SESSION['search_rate_limit'][$bucketKey][] = $now;
        $requestsInWindow = count($_SESSION['search_rate_limit'][$bucketKey]);

        if (!isset($_SESSION['search_rate_limit_alert']) || !is_array($_SESSION['search_rate_limit_alert'])) {
            $_SESSION['search_rate_limit_alert'] = [];
        }
        $lastWarnAt = (int)($_SESSION['search_rate_limit_alert'][$bucketKey] ?? 0);
        if ($requestsInWindow >= $warningThreshold && ($now - $lastWarnAt) >= $rateLimitWindowSeconds) {
            $logSuspiciousSearch('high_frequency_warning', [
                'ip' => $clientIp,
                'requests_in_window' => $requestsInWindow,
                'window_seconds' => $rateLimitWindowSeconds,
                'threshold' => $warningThreshold,
                'backend' => 'session',
                'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ]);
            $_SESSION['search_rate_limit_alert'][$bucketKey] = $now;
        }

        if ($requestsInWindow > $rateLimitMaxRequests) {
            $logSuspiciousSearch('rate_limit_exceeded', [
                'ip' => $clientIp,
                'requests_in_window' => $requestsInWindow,
                'window_seconds' => $rateLimitWindowSeconds,
                'max_requests' => $rateLimitMaxRequests,
                'backend' => 'session',
                'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ]);
            header('HTTP/1.1 429 Too Many Requests');
            header('Retry-After: 60');
            exit('Terlalu banyak request pencarian. Coba lagi dalam 1 menit.');
        }
    }
}

$searchQuery = "";
$searchTooLong = false;
if ($isValidGetCsrf && isset($_GET['search'])) {
    $rawSearchQuery = trim((string)$_GET['search']);
    if ($rawSearchQuery !== '') {
        if (mb_strlen($rawSearchQuery) > 200) {
            $searchTooLong = true;
            $searchQuery = mb_substr($rawSearchQuery, 0, 200);
            $logSuspiciousSearch('search_too_long', [
                'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'),
                'search_length' => mb_strlen($rawSearchQuery),
                'search_preview' => mb_substr($rawSearchQuery, 0, 120),
                'user_agent' => (string)($_SERVER['HTTP_USER_AGENT'] ?? ''),
            ]);
        } else {
            $searchQuery = $rawSearchQuery;
        }
    }
}

$genreFilter = [];
$validGenres = [];
$cacheExpired = (time() - ($_SESSION['cached_genres_at'] ?? 0)) > 300;
    if (empty($_SESSION['cached_genres']) || $cacheExpired) {
        $genreWhitelistStmt = $conn->prepare("SELECT nama FROM genre");
        if ($genreWhitelistStmt && $genreWhitelistStmt->execute()) {
            $genreWhitelistRes = $genreWhitelistStmt->get_result();
            while ($genreWhitelistRes && ($genreRow = $genreWhitelistRes->fetch_assoc())) {
                $genreName = isset($genreRow['nama']) ? trim((string)$genreRow['nama']) : '';
                if ($genreName !== '') {
                    $validGenres[] = $genreName;
                }
            }
        }
        if ($genreWhitelistStmt) {
            $genreWhitelistStmt->close();
        }
        $_SESSION['cached_genres'] = $validGenres;
        $_SESSION['cached_genres_at'] = time();
    } else {
        $validGenres = $_SESSION['cached_genres'] ?? [];
    }

if ($isValidGetCsrf && isset($_GET['genre']) && is_array($_GET['genre'])) {
    $genreFilter = array_filter($_GET['genre'], function($val) {
        return !empty($val);
    });

    if (!empty($validGenres)) {
        $genreFilter = array_values(array_intersect($genreFilter, $validGenres));
    } else {
        $genreFilter = [];
    }
}

$statusFilter = [];
if ($isValidGetCsrf && isset($_GET['status']) && is_array($_GET['status'])) {
    $statusFilter = array_filter($_GET['status'], function($val) {
        return !empty($val);
    });

    $validStatuses = ['Ongoing', 'Hiatus', 'Completed'];
    $statusFilter = array_values(array_intersect($statusFilter, $validStatuses));
}

$ratingFilter = [];
if ($isValidGetCsrf && isset($_GET['rating']) && is_array($_GET['rating'])) {
    $ratingFilter = array_values(array_filter(array_map('intval', $_GET['rating']), function($val) {
        return $val >= 1 && $val <= 5;
    }));
}

$sort = $isValidGetCsrf ? ($_GET['sort'] ?? 'newest') : 'newest';

$limit = 15;
$page = ($isValidGetCsrf && isset($_GET['page'])) ? (int)$_GET['page'] : 1;
if ($page < 1) {
    $page = 1;
}
$offset = ($page - 1) * $limit;

$whereConditions = [];
$params = [];
$types = "";

if ($searchTooLong) {
    $whereConditions[] = "1 = 0";
}

if (!empty($searchQuery)) {
    $whereConditions[] = "(k.judul LIKE ? OR k.pengarang LIKE ? OR g.nama LIKE ?)";
    $searchTerm = "%" . $searchQuery . "%";
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $params[] = $searchTerm;
    $types .= "sss";
}

if (!empty($genreFilter)) {
    $placeholders = implode(',', array_fill(0, count($genreFilter), '?'));
    $whereConditions[] = "g.nama IN ($placeholders)";
    foreach ($genreFilter as $genre) {
        $params[] = $genre;
        $types .= "s";
    }
}

if (!empty($statusFilter)) {
    $placeholders = implode(',', array_fill(0, count($statusFilter), '?'));
    $whereConditions[] = "k.status IN ($placeholders)";
    foreach ($statusFilter as $status) {
        $params[] = $status;
        $types .= "s";
    }
}

if (!empty($ratingFilter)) {
    $minRating = min($ratingFilter);
    $whereConditions[] = "(SELECT COALESCE(ROUND(AVG(kr.rating), 1), 0) FROM komik_rating kr WHERE kr.komik_id = k.id) >= ?";
    $params[] = $minRating;
    $types .= "i";
}

$whereClause = "";
if (!empty($whereConditions)) {
    $whereClause = "WHERE " . implode(" AND ", $whereConditions);
}

$countSql = "SELECT COUNT(DISTINCT k.id) as total FROM komik k 
             LEFT JOIN komik_genre kg ON k.id = kg.komik_id 
             LEFT JOIN genre g ON kg.genre_id = g.id 
             $whereClause";

$stmtCount = $conn->prepare($countSql);
if (!empty($params)) {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$resultCount = $stmtCount->get_result();
$totalKomik = 0;
if ($row = $resultCount->fetch_assoc()) {
    $totalKomik = (int)$row['total'];
}
$stmtCount->close();

$totalPages = ceil($totalKomik / $limit);

$orderBy = "k.created_at DESC"; 
switch ($sort) {
    case 'oldest':
        $orderBy = "k.created_at ASC";
        break;
    case 'title_asc':
        $orderBy = "k.judul ASC";
        break;
    case 'title_desc':
        $orderBy = "k.judul DESC";
        break;
    default: 
        $orderBy = "k.created_at DESC";
        break;
}

$sql = "SELECT DISTINCT
    k.id,
    k.judul,
    k.pengarang,
    k.status,
    k.created_at,
    COALESCE((
        SELECT GROUP_CONCAT(g2.nama ORDER BY g2.nama SEPARATOR ', ')
        FROM komik_genre kg2
        JOIN genre g2 ON g2.id = kg2.genre_id
        WHERE kg2.komik_id = k.id
    ), '-') AS genre_list,
    COALESCE((SELECT ROUND(AVG(kr.rating), 1) FROM komik_rating kr WHERE kr.komik_id = k.id), 0) AS avg_rating,
    COALESCE((SELECT COUNT(DISTINCT rbv.user_id) FROM riwayat_baca rbv WHERE rbv.komik_id = k.id), 0) AS viewer_count
    FROM komik k 
        LEFT JOIN komik_genre kg ON k.id = kg.komik_id 
        LEFT JOIN genre g ON kg.genre_id = g.id 
        $whereClause 
        ORDER BY $orderBy LIMIT ? OFFSET ?";

$stmt = $conn->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$types .= "ii";
$stmt->bind_param($types, ...$params);

$stmt->execute();
$result = $stmt->get_result();

$komikData = [];
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $komikData[] = $row;
    }
}

$stmt->close();
$conn->close();
?>
