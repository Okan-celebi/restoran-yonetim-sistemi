<?php
$footerRestoranAdi = function_exists('getSystemSetting')
    ? (trim(getSystemSetting('RestoranAdi', 'Restoran Sipariş & Yönetim')) ?: 'Restoran Sipariş & Yönetim')
    : 'Restoran Sipariş & Yönetim';
$footerRoot = $rootPath ?? './';
$appJsUrl = function_exists('assetUrl') ? assetUrl('assets/js/app.js', $footerRoot) : ($footerRoot . 'assets/js/app.js');
?>
</main>

<footer class="bg-white border-top py-2 mt-auto">
    <div class="container text-center">
        <span class="text-muted small"><?= htmlspecialchars($footerRestoranAdi) ?> &copy; <?= date('Y') ?></span>
    </div>
</footer>

<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<!-- Custom JS -->
<script src="<?= htmlspecialchars($appJsUrl) ?>"></script>
</body>
</html>
