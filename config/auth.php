<?php
/**
 * Rol Bazlı Yetkilendirme ve Oturum (Session) Yönetimi
 */

if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

/**
 * Kullanıcı giriş yapmış mı kontrolü
 */
function isLoggedIn(): bool {
    return isset($_SESSION['user']) && !empty($_SESSION['user']['id']);
}

/**
 * Giriş yapan kullanıcının bilgilerini döner
 */
function currentUser(): ?array {
    return $_SESSION['user'] ?? null;
}

/**
 * Kullanıcının belirtilen role/rollere sahip olup olmadığını kontrol eder
 */
function hasRole($roles): bool {
    if (!isLoggedIn()) {
        return false;
    }

    $userRole = $_SESSION['user']['rol'] ?? '';
    if (is_array($roles)) {
        return in_array($userRole, $roles, true);
    }

    return $userRole === $roles;
}

/**
 * Sayfayı yetkisiz erişimlere karşı korur
 * @param array $allowedRoles İzin verilen roller listesi (boşsa sadece giriş yapılmış olması yeterli)
 */
function requireAuth(array $allowedRoles = []): void {
    $prefix = (strpos($_SERVER['PHP_SELF'] ?? '', '/yonetici/') !== false ||
               strpos($_SERVER['PHP_SELF'] ?? '', '/garson/') !== false ||
               strpos($_SERVER['PHP_SELF'] ?? '', '/mutfak/') !== false ||
               strpos($_SERVER['PHP_SELF'] ?? '', '/kasa/') !== false) ? '../' : './';

    if (!isLoggedIn()) {
        header("Location: {$prefix}login.php?auth_required=1");
        exit;
    }

    if (!empty($allowedRoles) && !hasRole($allowedRoles)) {
        $user = currentUser();
        $rawRole = (string)($user['rol'] ?? '');
        $userRole = htmlspecialchars($rawRole !== '' ? $rawRole : 'Bilinmiyor', ENT_QUOTES, 'UTF-8');
        $allowedList = htmlspecialchars(implode(', ', $allowedRoles), ENT_QUOTES, 'UTF-8');
        $dashHref = htmlspecialchars(getRoleDashboardUrl($rawRole, $prefix), ENT_QUOTES, 'UTF-8');
        $logoutHref = htmlspecialchars($prefix . 'logout.php', ENT_QUOTES, 'UTF-8');

        die("
        <!DOCTYPE html>
        <html lang='tr'>
        <head>
            <meta charset='UTF-8'>
            <title>Yetkisiz Erişim Engellendi</title>
            <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'>
        </head>
        <body class='bg-light d-flex align-items-center' style='min-height: 100vh;'>
            <div class='container' style='max-width: 540px;'>
                <div class='card shadow-sm border-danger'>
                    <div class='card-header bg-danger text-white text-center py-3'>
                        <h4 class='mb-0'>⚠️ Erişim İzni Bulunmuyor</h4>
                    </div>
                    <div class='card-body p-4 text-center'>
                        <p class='text-muted mb-2'>Bu sayfaya yalnızca <strong>{$allowedList}</strong> yetkisine sahip kullanıcılar erişebilir.</p>
                        <p class='badge bg-secondary fs-6 mb-4'>Mevcut Rolünüz: {$userRole}</p>
                        <div class='d-grid gap-2'>
                            <a href='{$dashHref}' class='btn btn-primary'>Kendi Panelime Git</a>
                            <a href='{$logoutHref}' class='btn btn-outline-secondary'>Farklı Kullanıcı ile Giriş Yap</a>
                        </div>
                    </div>
                </div>
            </div>
        </body>
        </html>
        ");
    }
}

/**
 * Rolüne göre panel yönlendirme URL'si üretir
 */
function getRoleDashboardUrl(string $role, string $prefix = ''): string {
    switch ($role) {
        case 'Yönetici':
            return $prefix . 'yonetici/index.php';
        case 'Garson':
            return $prefix . 'garson/index.php';
        case 'Mutfak':
            return $prefix . 'mutfak/index.php';
        case 'Kasa':
            return $prefix . 'kasa/index.php';
        default:
            return $prefix . 'index.php';
    }
}

/**
 * Kullanıcı giriş yaptığında oturum değişkenlerini ayarlar
 */
function loginUser(array $user): void {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }

    $_SESSION['user'] = [
        'id' => $user['KullanıcıİD'] ?? $user['KullanıcıID'] ?? 0,
        'ad' => $user['Ad'] ?? '',
        'soyad' => $user['Soyad'] ?? '',
        'tam_ad' => trim(($user['Ad'] ?? '') . ' ' . ($user['Soyad'] ?? '')),
        'rol' => $user['Rol'] ?? '',
        'login_time' => time()
    ];
}

/**
 * Oturumu sonlandırır ve temizler
 */
function logoutUser(): void {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    @session_destroy();
}
