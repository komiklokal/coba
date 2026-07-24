<?php
include("config.php");
$username = $_SESSION['username'] ?? null;
if ($username === null || $username === '') {
  header('Location: ../login/login.php');
  exit();
}
$sql = "SELECT id, judul FROM komik WHERE user_nama = ? OR pengarang = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("ss", $username, $username);
$stmt->execute();
$result = $stmt->get_result();
$prefill_comic_id = isset($_GET['comic_id']) ? (int)$_GET['comic_id'] : 0;
$comics = [];
while ($row = $result->fetch_assoc()) {
  $comics[] = $row;
}
$lock_comic_select = false;
$selected_comic = null;
if ($prefill_comic_id > 0) {
  foreach ($comics as $c) {
    if ((int)$c['id'] === $prefill_comic_id) {
      $lock_comic_select = true;
      $selected_comic = $c;
      break;
    }
  }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="uploadchapter.css?v123">
    <link rel="stylesheet" href="../dark-mode.css?v=<?php echo time(); ?>">
    <script src="../theme.js?v=<?php echo time(); ?>" defer></script>
  <script>
    document.documentElement.classList.add('page-loading');
  </script>
    <title>Upload Chapter</title>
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
    .page-loading #uploadChapterContent {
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
      animation: pageSpin 0.9s linear infinite;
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
    @keyframes pageSpin {
      from { transform: rotate(0deg); }
      to { transform: rotate(360deg); }
    }

    .custom-modal-overlay {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.5);
      backdrop-filter: blur(5px);
      display: flex;
      justify-content: center;
      align-items: center;
      z-index: 1000;
      opacity: 0;
      visibility: hidden;
      transition: all 0.3s ease;
    }
    .custom-modal-overlay.active {
      opacity: 1;
      visibility: visible;
    }
    .custom-modal {
      background: white;
      padding: 2.5rem;
      border-radius: 20px;
      box-shadow: 0 20px 60px rgba(0, 0, 0, 0.2);
      width: 90%;
      max-width: 450px;
      transform: translateY(30px) scale(0.95);
      opacity: 0;
      transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
      text-align: center;
      border: 1px solid rgba(255, 255, 255, 0.8);
    }
    .custom-modal-overlay.active .custom-modal {
      transform: translateY(0) scale(1);
      opacity: 1;
    }
    .modal-icon {
      font-size: 4rem;
      margin-bottom: 1.5rem;
    }
    .modal-icon.warning {
      color: #ed8936;
      animation: pulse-warning 2s infinite;
    }
    .modal-icon.success {
      color: #48bb78;
    }
    .modal-icon.error {
      color: #e53e3e;
    }
    .modal-title {
      font-size: 1.5rem;
      font-weight: 700;
      color: #2d3748;
      margin-bottom: 1rem;
    }
    .modal-message {
      color: #4a5568;
      font-size: 1.1rem;
      margin-bottom: 2rem;
      line-height: 1.6;
      white-space: pre-line;
    }
    .modal-actions {
      display: flex;
      gap: 1rem;
      justify-content: center;
    }
    .modal-btn {
      padding: 0.75rem 1.5rem;
      border-radius: 12px;
      font-weight: 600;
      font-size: 1rem;
      cursor: pointer;
      transition: all 0.3s ease;
      border: none;
      flex: 1;
    }
    .modal-btn-cancel {
      background: #edf2f7;
      color: #4a5568;
    }
    .modal-btn-cancel:hover {
      background: #e2e8f0;
      transform: translateY(-2px);
    }
    .modal-btn-confirm {
      background: linear-gradient(45deg, #e53e3e, #c53030);
      color: white;
      box-shadow: 0 4px 15px rgba(229, 62, 62, 0.3);
    }
    .modal-btn-confirm:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(229, 62, 62, 0.4);
    }
    .modal-btn-ok {
      background: linear-gradient(45deg, #667eea, #764ba2);
      color: white;
      box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
      max-width: 200px;
    }
    .modal-btn-ok:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(102, 126, 234, 0.4);
    }
    @keyframes pulse-warning {
      0% { transform: scale(1); }
      50% { transform: scale(1.1); }
      100% { transform: scale(1); }
    }

    #previewChapterImages {
      position: relative;
    }
    .chapter-preview-loading {
      position: absolute;
      inset: 0;
      display: none;
      align-items: center;
      justify-content: center;
      padding: 1rem;
      background: rgba(0, 0, 0, 0.25);
      backdrop-filter: blur(4px);
      border-radius: 16px;
      z-index: 5;
    }
    #previewChapterImages.is-loading .chapter-preview-loading {
      display: flex;
    }
    .chapter-preview-loading-card {
      width: 100%;
      max-width: 420px;
      background: var(--bg-secondary, #ffffff);
      color: var(--text-primary, #2d3748);
      border-radius: 16px;
      padding: 1.25rem 1.5rem;
      text-align: center;
      box-shadow: 0 16px 40px rgba(0, 0, 0, 0.2);
    }
    .chapter-preview-loading-spinner {
      width: 44px;
      height: 44px;
      border-radius: 999px;
      border: 5px solid rgba(148, 163, 184, 0.35);
      border-top-color: var(--accent-color, #667eea);
      margin: 0 auto 0.75rem;
      animation: pageSpin 0.9s linear infinite;
    }
    .chapter-preview-loading-title {
      font-weight: 800;
      font-size: 1.05rem;
      margin-bottom: 0.25rem;
    }
    .chapter-preview-loading-sub {
      color: var(--text-secondary, #4a5568);
      font-weight: 600;
      font-size: 0.95rem;
    }
  </style>
</head>
<body>
  <div id="loadingOverlay" aria-hidden="true">
    <div class="loading-card" role="status" aria-live="polite">
      <div class="loading-spinner"></div>
      <div class="loading-title" id="pageLoadingTitle">Memuat Upload Chapter...</div>
      <div class="loading-sub" id="pageLoadingSub">Tunggu sesuai koneksi internet Anda</div>
    </div>
  </div>
  <div id="uploadChapterContent">
    <div class="navbar">
    <div class="navbar-container">
      <div class="navbar-brand">
        <i class="fas fa-book-open"></i>
        <h1>Upload Chapter</h1>
      </div>
    </div>
    </div>
    <form id="chapterForm" action="uploadchapter_action.php" method="POST" enctype="multipart/form-data">
        <div id="chapterSection" class="container">
            <div class="form-group">
                <label for="comic">Pilih Komik</label>
              <select name="comic_id" id="comic" required <?= $lock_comic_select ? 'disabled' : ''; ?>>
                <?php if ($lock_comic_select && $selected_comic): ?>
                  <option value="<?= $selected_comic['id']; ?>" selected><?= htmlspecialchars($selected_comic['judul']); ?></option>
                <?php else: ?>
                  <option value="">-- Pilih Komik --</option>
                  <?php foreach ($comics as $comic): ?>
                    <option value="<?= $comic['id']; ?>"><?= htmlspecialchars($comic['judul']); ?></option>
                  <?php endforeach; ?>
                <?php endif; ?>
                </select>
              <?php if ($lock_comic_select): ?>
                <input type="hidden" name="comic_id" value="<?= htmlspecialchars((string)$prefill_comic_id); ?>">
              <?php endif; ?>
                <div class="error" id="comicError"></div>
            </div>
            <div class="form-group">
                <label for="judul">Judul Chapter</label>
                <input type="text" id="judul" name="judul" placeholder="Masukkan Judul Chapter" required>
                <div class="error" id="judulError"></div>
            </div>
            <div class="form-group">
                <label for="chapterImages">Unggah Halaman Chapter (bisa lebih dari 10 gambar)</label>
                <div class="file-input-wrapper">
                    <input type="file" id="chapterImages" name="images[]" accept="image/*" multiple>
                    <div class="file-input-display" id="chapterImagesDisplay" tabindex="0" role="button" aria-label="Pilih gambar chapter">
                      <span class="file-input-button"><i class="fas fa-cloud-upload-alt"></i> Pilih File</span>
                      <span class="file-input-text" id="fileInputText">Drag & drop file di sini atau klik untuk memilih</span>
                    </div>
                </div>
                <div class="error" id="chapterImagesError"></div>
            </div>

            <div id="previewChapterImages" class="preview">
              <h2>Preview Halaman Chapter</h2>
              <div class="chapter-preview-loading" aria-hidden="true">
                <div class="chapter-preview-loading-card" role="status" aria-live="polite">
                  <div class="chapter-preview-loading-spinner"></div>
                  <div class="chapter-preview-loading-title" id="chapterPreviewLoadingTitle">Memuat halaman chapter...</div>
                  <div class="chapter-preview-loading-sub" id="chapterPreviewLoadingSub">Tunggu sebentar</div>
                </div>
              </div>
              <div class="preview-scroll-container">
                <div id="previewChapterImagesContainer"></div>
                <div class="scroll-nav" id="scrollNav">
                  <button type="button" class="scroll-btn" id="scrollUp" disabled aria-label="Scroll ke atas"><i class="fas fa-chevron-up"></i></button>
                  <span class="scroll-info" id="scrollInfo">0 gambar dipilih</span>
                  <button type="button" class="scroll-btn" id="scrollDown" disabled aria-label="Scroll ke bawah"><i class="fas fa-chevron-down"></i></button>
                </div>
              </div>
            </div>

            <div class="navigation-buttons">
              <div></div>
              <button type="submit" class="btn-submit">Upload Chapter</button>
              <div></div>
            </div>
        </div>
    </form>

    <div class="custom-modal-overlay" id="confirmModal" aria-hidden="true">
      <div class="custom-modal">
        <div class="modal-icon warning"><i class="fas fa-exclamation-triangle"></i></div>
        <div class="modal-title" id="confirmTitle">Konfirmasi</div>
        <div class="modal-message" id="confirmMessage">Apakah Anda yakin?</div>
        <div class="modal-actions">
          <button type="button" class="modal-btn modal-btn-cancel" id="confirmCancelBtn">Batal</button>
          <button type="button" class="modal-btn modal-btn-confirm" id="confirmOkBtn">Ya</button>
        </div>
      </div>
    </div>
    <div class="custom-modal-overlay" id="alertModal" aria-hidden="true">
      <div class="custom-modal">
        <div class="modal-icon" id="alertIcon"><i class="fas fa-check-circle"></i></div>
        <div class="modal-title" id="alertTitle">Informasi</div>
        <div class="modal-message" id="alertMessage">Pesan informasi disini.</div>
        <div class="modal-actions">
          <button type="button" class="modal-btn modal-btn-ok" id="alertOkBtn">Mengerti</button>
        </div>
      </div>
    </div>

  <script>
      const confirmModal = document.getElementById('confirmModal');
      const confirmCancelBtn = document.getElementById('confirmCancelBtn');
      const confirmOkBtn = document.getElementById('confirmOkBtn');
      const confirmTitle = document.getElementById('confirmTitle');
      const confirmMessage = document.getElementById('confirmMessage');
      const alertModal = document.getElementById('alertModal');
      const alertIcon = document.getElementById('alertIcon');
      const alertTitle = document.getElementById('alertTitle');
      const alertMessage = document.getElementById('alertMessage');
      const alertOkBtn = document.getElementById('alertOkBtn');
      let confirmCallback = null;
      let alertCallback = null;
      function showConfirm(optionsOrCallback) {
        let options = {};
        if (typeof optionsOrCallback === 'function') {
        options.onConfirm = optionsOrCallback;
        } else {
        options = optionsOrCallback || {};
        }
        confirmTitle.textContent = options.title || 'Konfirmasi';
        confirmMessage.textContent = options.message || 'Apakah Anda yakin?';
        confirmCancelBtn.textContent = options.cancelText || 'Batal';
        confirmOkBtn.textContent = options.okText || 'Ya';
        confirmCallback = options.onConfirm || null;
        confirmModal.classList.add('active');
      }
      confirmCancelBtn.addEventListener('click', () => {
        confirmModal.classList.remove('active');
        confirmCallback = null;
      });
      confirmOkBtn.addEventListener('click', () => {
        confirmModal.classList.remove('active');
        if (confirmCallback) confirmCallback();
      });
      let alertRedirectUrl = null;
      function showAlert(type, title, message, reload = false, redirectUrl = null) {
        alertTitle.textContent = title;
        alertMessage.textContent = message;
        alertRedirectUrl = redirectUrl;
        if (type === 'success') {
        alertIcon.className = 'modal-icon success';
        alertIcon.innerHTML = '<i class="fas fa-check-circle"></i>';
        } else if (type === 'error') {
        alertIcon.className = 'modal-icon error';
        alertIcon.innerHTML = '<i class="fas fa-times-circle"></i>';
        } else {
        alertIcon.className = 'modal-icon warning';
        alertIcon.innerHTML = '<i class="fas fa-info-circle"></i>';
        }
        alertCallback = reload ? () => location.reload() : null;
        alertModal.classList.add('active');
      }
      alertOkBtn.addEventListener('click', () => {
        alertModal.classList.remove('active');
        if (alertRedirectUrl) {
          window.location.href = alertRedirectUrl;
          return;
        }
        if (alertCallback) alertCallback();
      });
    let selectedChapterImages = [];
    let chapterPreviewRenderToken = 0;
    let draggedChapterImageIndex = null;
    const MAX_IMAGE_BYTES = 500 * 1024; // 500KB
    const chapterImagesInput = document.getElementById('chapterImages');
    const previewChapterImagesContainer = document.getElementById('previewChapterImagesContainer');
    const previewChapterImagesDiv = document.getElementById('previewChapterImages');
    const chapterSection = document.getElementById('chapterSection');
    function setChapterPreviewLoading(isLoading, titleText = 'Memuat halaman chapter...', subText = 'Tunggu sebentar') {
      if (!previewChapterImagesDiv) return;
      const titleEl = document.getElementById('chapterPreviewLoadingTitle');
      const subEl = document.getElementById('chapterPreviewLoadingSub');
      if (titleEl) titleEl.textContent = titleText;
      if (subEl) subEl.textContent = subText;
      if (isLoading) {
        previewChapterImagesDiv.classList.add('is-loading');
      } else {
        previewChapterImagesDiv.classList.remove('is-loading');
      }
    }
    chapterImagesInput.addEventListener('change', function(event) {
      const files = event.target.files;
      let rejected = 0;
      for (let i = 0; i < files.length; i++) {
        if (files[i].type.startsWith('image/')) {
          if (files[i].size > MAX_IMAGE_BYTES) {
            rejected++;
            continue;
          }
          selectedChapterImages.push(files[i]);
        }
      }
      if (rejected > 0) {
        const errEl = document.getElementById('chapterImagesError');
        if (errEl) errEl.textContent = 'Ada gambar yang ukurannya lebih dari 500KB dan tidak dimasukkan.';
        showAlert('warning', 'Tidak Valid', 'Ukuran gambar terlalu besar! Maksimal 500KB per file.');
      } else {
        const errEl = document.getElementById('chapterImagesError');
        if (errEl) errEl.textContent = '';
      }
      updateFileInputText();
      renderChapterImagePreviews();
    });
    function renderChapterImagePreviews() {
      const renderToken = ++chapterPreviewRenderToken;
      const container = previewChapterImagesContainer;
      const scrollNav = document.getElementById('scrollNav');
      const scrollInfo = document.getElementById('scrollInfo');
      container.innerHTML = "";
      if (selectedChapterImages.length > 0) {
        previewChapterImagesDiv.style.display = "flex";
        previewChapterImagesDiv.classList.add('visible');
        setChapterPreviewLoading(true, 'Memuat halaman chapter...', 'Memproses gambar yang dipilih');
        if (selectedChapterImages.length > 6) {
          scrollNav.classList.add('active');
          container.classList.add('preview-scroll-wrapper');
          container.style.overflowY = 'auto';
          container.style.maxHeight = '600px';
          scrollInfo.textContent = `Menampilkan 6 dari ${selectedChapterImages.length} gambar`;
        } else {
          scrollNav.classList.remove('active');
          container.classList.remove('preview-scroll-wrapper');
          container.style.overflowY = 'visible';
          container.style.maxHeight = 'none';
        }
      } else {
        previewChapterImagesDiv.style.display = "none";
        previewChapterImagesDiv.classList.remove('visible');
        scrollNav.classList.remove('active');
        setChapterPreviewLoading(false);
      }
      if (selectedChapterImages.length === 0) {
        return;
      }
      const filesSnapshot = Array.from(selectedChapterImages);
      const tasks = filesSnapshot.map((file, index) => {
        return new Promise((resolve) => {
          const previewItem = document.createElement('div');
          previewItem.classList.add('preview-item');
          previewItem.draggable = true;
          previewItem.style.cursor = 'grab';

          previewItem.addEventListener('dragstart', function(e) {
            draggedChapterImageIndex = index;
            previewItem.classList.add('dragging');
            if (e.dataTransfer) {
              e.dataTransfer.effectAllowed = 'move';
              e.dataTransfer.setData('text/plain', String(index));
            }
          });

          previewItem.addEventListener('dragend', function() {
            previewItem.classList.remove('dragging');
            previewItem.classList.remove('drag-over');
            draggedChapterImageIndex = null;
          });

          previewItem.addEventListener('dragover', function(e) {
            e.preventDefault();
            e.stopPropagation();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            previewItem.classList.add('drag-over');
          });

          previewItem.addEventListener('dragleave', function() {
            previewItem.classList.remove('drag-over');
          });

          previewItem.addEventListener('drop', function(e) {
            e.preventDefault();
            e.stopPropagation();
            previewItem.classList.remove('drag-over');

            if (draggedChapterImageIndex === null) return;
            if (draggedChapterImageIndex === index) return;

            const movedFile = selectedChapterImages.splice(draggedChapterImageIndex, 1)[0];
            selectedChapterImages.splice(index, 0, movedFile);
            renderChapterImagePreviews();
            updateFileInputText();
          });

          const img = document.createElement('img');
          img.classList.add('chapter-image');
          img.setAttribute('data-aspect', '4-5');

          const controls = document.createElement('div');
          controls.classList.add('preview-image-controls');

          const pageNumber = document.createElement('span');
          pageNumber.classList.add('preview-page-number');
          pageNumber.textContent = `Hal. ${index + 1}`;

          const deleteBtn = document.createElement('button');
          deleteBtn.type = 'button';
          deleteBtn.classList.add('preview-delete-btn');
          deleteBtn.innerHTML = '<i class="fas fa-trash-alt"></i>';
          deleteBtn.addEventListener('click', function() {
            const idx = selectedChapterImages.indexOf(file);
            if (idx > -1) selectedChapterImages.splice(idx, 1);
            renderChapterImagePreviews();
            updateFileInputText();
          });

          controls.appendChild(pageNumber);
          controls.appendChild(deleteBtn);
          previewItem.appendChild(img);
          previewItem.appendChild(controls);
          container.appendChild(previewItem);

          const reader = new FileReader();
          reader.onload = function(e) {
            if (renderToken !== chapterPreviewRenderToken) {
              resolve();
              return;
            }
            const finalize = () => {
              const aspectRatio = img.naturalHeight ? (img.naturalWidth / img.naturalHeight) : 0;
              if (aspectRatio && Math.abs(aspectRatio - 0.8) < 0.1) {
                img.setAttribute('data-optimized', '800x1000');
              }
              resolve();
            };
            img.onload = finalize;
            img.onerror = () => resolve();
            img.src = e.target.result;
            if (img.complete) {
              setTimeout(() => {
                if (renderToken === chapterPreviewRenderToken) finalize();
              }, 0);
            }
          };
          reader.onerror = () => resolve();
          reader.readAsDataURL(file);
        });
      });
      Promise.all(tasks).then(() => {
        if (renderToken !== chapterPreviewRenderToken) return;
        setChapterPreviewLoading(false);
        setupScrollNavigation();
        if (scrollInfo && selectedChapterImages.length <= 6) {
          scrollInfo.textContent = `${selectedChapterImages.length} gambar dipilih`;
        }
      });
    }
    function setupScrollNavigation() {
      const container = previewChapterImagesContainer;
      const scrollUp = document.getElementById('scrollUp');
      const scrollDown = document.getElementById('scrollDown');
      const scrollInfo = document.getElementById('scrollInfo');
      if (selectedChapterImages.length <= 6) return;
      const itemHeight = 320; 
      function updateScrollInfo() {
        const scrollPosition = container.scrollTop;
        const maxScroll = container.scrollHeight - container.clientHeight;
        scrollInfo.textContent = `Scroll untuk melihat ${selectedChapterImages.length - 6} gambar lainnya`;
        scrollUp.disabled = scrollPosition <= 0;
        scrollDown.disabled = scrollPosition >= maxScroll;
      }
      scrollUp.onclick = () => {
        container.scrollBy({ top: -itemHeight, behavior: 'smooth' });
        setTimeout(updateScrollInfo, 300);
      };
      scrollDown.onclick = () => {
        container.scrollBy({ top: itemHeight, behavior: 'smooth' });
        setTimeout(updateScrollInfo, 300);
      };
      container.onscroll = updateScrollInfo;
      setTimeout(updateScrollInfo, 100);
    }
    function updateFileInputText() {
      const fileInputText = document.getElementById('fileInputText');
      if (selectedChapterImages.length > 0) {
        fileInputText.textContent = `${selectedChapterImages.length} file(s) dipilih`;
      } else {
        fileInputText.textContent = 'Drag & drop file di sini atau klik untuk memilih';
      }
    }
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
      chapterSection.addEventListener(eventName, preventDefaults, false);
    });
    function preventDefaults(e) {
      e.preventDefault();
      e.stopPropagation();
    }
    ['dragenter', 'dragover'].forEach(eventName => {
      chapterSection.addEventListener(eventName, highlightChapter, false);
    });
    ['dragleave', 'drop'].forEach(eventName => {
      chapterSection.addEventListener(eventName, unhighlightChapter, false);
    });
    function highlightChapter(e) {
      const display = document.getElementById('chapterImagesDisplay');
      if (chapterSection.contains(e.target)) {
        display.style.borderColor = '#667eea';
        display.style.background = 'rgba(247, 250, 252, 1)';
        chapterSection.style.background = 'rgba(102, 126, 234, 0.05)';
        chapterSection.style.transform = 'scale(1.01)';
      }
    }
    function unhighlightChapter(e) {
      const display = document.getElementById('chapterImagesDisplay');
      display.style.borderColor = '#cbd5e0';
      display.style.background = 'rgba(247, 250, 252, 0.9)';
      chapterSection.style.background = '';
      chapterSection.style.transform = '';
    }
    chapterSection.addEventListener('drop', handleChapterDrop, false);
    function handleChapterDrop(e) {
      const dt = e.dataTransfer;
      const files = dt.files;
      let rejected = 0;
      for (let i = 0; i < files.length; i++) {
        if (files[i].type.startsWith('image/')) {
          if (files[i].size > MAX_IMAGE_BYTES) {
            rejected++;
            continue;
          }
          selectedChapterImages.push(files[i]);
        }
      }
      if (rejected > 0) {
        const errEl = document.getElementById('chapterImagesError');
        if (errEl) errEl.textContent = 'Ada gambar yang ukurannya lebih dari 500KB dan tidak dimasukkan.';
        showAlert('warning', 'Tidak Valid', 'Ukuran gambar terlalu besar! Maksimal 500KB per file.');
      } else {
        const errEl = document.getElementById('chapterImagesError');
        if (errEl) errEl.textContent = '';
      }
      updateFileInputText();
      renderChapterImagePreviews();
    }
    document.getElementById('chapterForm').addEventListener('submit', function(event) {
      event.preventDefault();
      document.querySelectorAll('.error').forEach(error => error.textContent = '');
      let hasError = false;
      const comic = document.getElementById('comic').value.trim();
      const judul = document.getElementById('judul').value.trim();
      if (comic === '') {
        document.getElementById('comicError').textContent = "Pilih komik terlebih dahulu.";
        hasError = true;
      }
      if (judul === "") {
        document.getElementById('judulError').textContent = "Judul chapter harus diisi.";
        hasError = true;
      }
      if (selectedChapterImages.length === 0) {
        document.getElementById('chapterImagesError').textContent = "Upload minimal 1 gambar chapter.";
        hasError = true;
      }
      if (hasError) {
        return;
      }
      showConfirm({
        title: 'Upload Chapter?',
        message: 'Pastikan komik, judul, dan gambar sudah benar.',
        okText: 'Ya, Upload',
        cancelText: 'Batal',
        onConfirm: () => {
          const submitBtn = this.querySelector('.btn-submit');
          submitBtn.classList.add('loading');
          submitBtn.textContent = 'Mengupload...';
          submitBtn.disabled = true;
          const loadingTitle = document.getElementById('pageLoadingTitle');
          const loadingSub = document.getElementById('pageLoadingSub');
          if (loadingTitle) loadingTitle.textContent = 'Mengupload Chapter...';
          if (loadingSub) loadingSub.textContent = 'Tunggu sesuai koneksi internet Anda';
          document.documentElement.classList.add('page-loading');
          const formData = new FormData();
          formData.append('comic_id', comic);
          formData.append('judul', judul);
          selectedChapterImages.forEach(file => {
            formData.append('images[]', file);
          });
          fetch('uploadchapter_action.php', {
            method: 'POST',
            body: formData
          })
          .then(async (response) => {
            if (response.status === 401) {
              window.location.href = '../login/login.php';
              return '';
            }
            const text = await response.text();
            if (!response.ok) {
              throw new Error(text || 'Terjadi kesalahan saat mengupload chapter.');
            }
            return text;
          })
          .then(result => {
            document.documentElement.classList.remove('page-loading');
            if (!result) {
              showAlert('error', 'Gagal', 'Terjadi kesalahan saat mengupload chapter.');
              submitBtn.classList.remove('loading');
              submitBtn.textContent = 'Upload Chapter';
              submitBtn.disabled = false;
              return;
            }
            const lowered = String(result).toLowerCase();
            const isSuccess = lowered.includes('berhasil') && !lowered.includes('gagal');
            if (isSuccess) {
              showAlert('success', 'Berhasil', result, false, '../creator/creator.php');
            } else {
              showAlert('error', 'Gagal', result, false);
            }
          })
          .catch(error => {
            console.error('Error:', error);
            document.documentElement.classList.remove('page-loading');
            submitBtn.classList.remove('loading');
            submitBtn.textContent = 'Upload Chapter';
            submitBtn.disabled = false;
            showAlert('error', 'Gagal', (error && error.message) ? error.message : 'Terjadi kesalahan saat mengupload chapter.');
          });
        }
      });
    });
  </script>
  <script>
    function revealUploadChapter() {
      document.documentElement.classList.remove('page-loading');
    }
    window.addEventListener('load', revealUploadChapter);
    window.addEventListener('pageshow', revealUploadChapter);
  </script>
    </div>
</body>
</html>
