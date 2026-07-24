<?php
session_start();

if (!isset($_SESSION['username'])) {
	header('Location: ../dashboard.php');
	exit();
}

$initialLang = $_SESSION['lang'] ?? 'id';
?>

<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>Bahasa - Komik Lokal</title>
	<link rel="stylesheet" href="bahasa.css?v=<?php echo time(); ?>">
	<link rel="stylesheet" href="../dark-mode.css?v=<?php echo time(); ?>">
	<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
	<script src="../theme.js?v=<?php echo time(); ?>" defer></script>
</head>
<body>
	<div class="navbar">
		<div class="navbar-container">
			<div class="navbar-brand">
				<i class="fas fa-book-open"></i>
				<h1>Bahasa</h1>
			</div>
		</div>
	</div>

	<div class="container">
		<h2>Pilih Bahasa</h2>

		<div class="lang-list" role="list">
			<button type="button" class="lang-option" data-lang="id">
				<span class="lang-title">Indonesia</span>
				<span class="lang-sub">Bahasa Indonesia</span>
			</button>
			<button type="button" class="lang-option" data-lang="en">
				<span class="lang-title">English</span>
				<span class="lang-sub">English</span>
			</button>
		</div>

		<div class="status" id="statusText" aria-live="polite"></div>

		<a class="back-btn" href="../setting.php">
			<i class="fas fa-arrow-left"></i> Kembali ke Setting
		</a>
	</div>

	<script>
		window.__INITIAL_LANG__ = <?php echo json_encode($initialLang); ?>;
	</script>
	<script src="bahasa.js?v=<?php echo time(); ?>" defer></script>
</body>
</html>
