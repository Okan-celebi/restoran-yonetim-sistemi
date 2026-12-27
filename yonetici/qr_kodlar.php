<?php
/**
 * Eski Masa QR Kodları sayfası — Tek merkez olan Baskı & Tasarım Merkezi'ne yönlendirilir.
 */
require_once __DIR__ . '/../config/auth.php';
requireAuth(['Yönetici']);

header('Location: baski_merkezi.php?sekme=qr');
exit;
