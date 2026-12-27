<?php
/**
 * Merkezi Veritabanı Bağlantı ve Yönetim Dosyası
 * Türkçe Karakter ve UTF-8 Tam Uyum Katmanı
 */

// Türkiye saat dilimi (MS SQL GETDATE() ile tam senkron)
date_default_timezone_set('Europe/Istanbul');

// Oturum henüz başlatılmadıysa başlat
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

// Varsayılan UTF-8 başlığı
if (!headers_sent() && php_sapi_name() !== 'cli') {
    header('Content-Type: text/html; charset=utf-8');
}

define('DB_SERVER', '.\\SQLEXPRESS');
define('DB_NAME', 'Restoran');

class DB {
    private static ?PDO $instance = null;
    private static string $driverUsed = '';
    private static ?array $systemSettingsCache = null;

    /**
     * Veritabanı bağlantı nesnesini döndürür (Singleton)
     */
    public static function getConnection(): PDO {
        if (self::$instance === null) {
            $server = DB_SERVER;
            $database = DB_NAME;
            $connected = false;
            $errors = [];

            // 1. ÖNCELİK: PDO sqlsrv sürücüsü
            if (in_array('sqlsrv', PDO::getAvailableDrivers())) {
                try {
                    $dsn = "sqlsrv:Server={$server};Database={$database};TrustServerCertificate=true;CharacterSet=UTF-8";
                    self::$instance = new PDO($dsn, null, null, [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                    ]);
                    self::$driverUsed = 'sqlsrv';
                    $connected = true;
                } catch (PDOException $e) {
                    $errors[] = "PDO sqlsrv: " . $e->getMessage();
                }
            }

            // 2. ÖNCELİK: PDO odbc sürücüsü
            if (!$connected && in_array('odbc', PDO::getAvailableDrivers())) {
                $odbcDrivers = [
                    "ODBC Driver 17 for SQL Server",
                    "ODBC Driver 18 for SQL Server",
                    "SQL Server"
                ];

                foreach ($odbcDrivers as $drv) {
                    try {
                        $trust = ($drv === "ODBC Driver 18 for SQL Server") ? ";TrustServerCertificate=yes;" : "";
                        $dsn = "odbc:Driver={{$drv}};Server={$server};Database={$database};Trusted_Connection=yes;{$trust}";
                        self::$instance = new PDO($dsn, null, null, [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
                        ]);
                        self::$driverUsed = 'odbc';
                        $connected = true;
                        break;
                    } catch (PDOException $e) {
                        $errors[] = "ODBC ({$drv}): " . $e->getMessage();
                    }
                }
            }

            if (!$connected) {
                die("<div style='font-family:Segoe UI,Tahoma,Geneva,Verdana,sans-serif;padding:24px;background:#fff0f3;color:#9e2a2b;border:2px solid #ffccd5;border-radius:10px;margin:30px auto;max-width:650px;'>"
                    . "<h3 style='margin-top:0;'>Restoran Veritabanı Bağlantı Hatası</h3>"
                    . "<p><strong>Sunucu:</strong> <code>" . htmlspecialchars($server) . "</code><br>"
                    . "<strong>Veritabanı:</strong> <code>" . htmlspecialchars($database) . "</code></p>"
                    . "<p>SQL Server bağlantısı kurulamadı. Hata detayları:</p>"
                    . "<pre style='background:#fff;padding:12px;border:1px solid #ffccd5;border-radius:6px;overflow-x:auto;'>" . htmlspecialchars(implode("\n", $errors), ENT_QUOTES, 'UTF-8') . "</pre>"
                    . "</div>");
            }
        }

        return self::$instance;
    }

    public static function getDriver(): string {
        if (self::$instance === null) {
            self::getConnection();
        }
        return self::$driverUsed;
    }

    /**
     * Gelen SQL sorgusunu ve parametrelerini sürücüye göre uygun kodlamaya dönüştürür
     */
    public static function prepareStatement(string $sql, array $params = []): array {
        $pdo = self::getConnection();

        if (self::$driverUsed === 'odbc') {
            $sqlEnc = mb_check_encoding($sql, 'UTF-8') ? mb_convert_encoding($sql, 'Windows-1254', 'UTF-8') : $sql;
            $paramsEnc = [];
            foreach ($params as $p) {
                if (is_string($p)) {
                    $paramsEnc[] = mb_check_encoding($p, 'UTF-8') ? mb_convert_encoding($p, 'Windows-1254', 'UTF-8') : $p;
                } else {
                    $paramsEnc[] = $p;
                }
            }
            $stmt = $pdo->prepare($sqlEnc);
            $stmt->execute($paramsEnc);
            return [$stmt, true];
        } else {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return [$stmt, false];
        }
    }

    /**
     * Veritabanından gelen veriyi UTF-8'e dönüştürür
     */
    public static function toUtf8($data) {
        if (self::$driverUsed === 'sqlsrv') {
            return $data;
        }

        if (is_array($data)) {
            $result = [];
            foreach ($data as $k => $v) {
                $cleanKey = is_string($k) ? mb_convert_encoding($k, 'UTF-8', 'Windows-1254') : $k;
                $cleanVal = self::toUtf8($v);
                $result[$cleanKey] = $cleanVal;
            }
            return $result;
        }

        if (is_string($data)) {
            return mb_convert_encoding($data, 'UTF-8', 'Windows-1254');
        }

        return $data;
    }

    /**
     * Tüm satırları dizi olarak döner (SELECT)
     */
    public static function query(string $sql, array $params = []): array {
        [$stmt, $needsConv] = self::prepareStatement($sql, $params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return $needsConv ? self::toUtf8($rows) : $rows;
    }

    /**
     * Tek satır veri döner (SELECT TOP 1)
     */
    public static function fetch(string $sql, array $params = []): ?array {
        [$stmt, $needsConv] = self::prepareStatement($sql, $params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        return $needsConv ? self::toUtf8($row) : $row;
    }

    /**
     * Tek bir sütun / skalar değer döner (örn: COUNT(*))
     */
    public static function fetchColumn(string $sql, array $params = []) {
        [$stmt, $needsConv] = self::prepareStatement($sql, $params);
        $val = $stmt->fetchColumn();
        if ($val === false) {
            return false;
        }
        return $needsConv && is_string($val) ? mb_convert_encoding($val, 'UTF-8', 'Windows-1254') : $val;
    }

    /**
     * INSERT, UPDATE, DELETE gibi komutları çalıştırır
     */
    public static function execute(string $sql, array $params = []): bool {
        [$stmt, ] = self::prepareStatement($sql, $params);
        return true;
    }

    /**
     * Transaction Başlat
     */
    public static function beginTransaction(): bool {
        return self::getConnection()->beginTransaction();
    }

    /**
     * Transaction Onayla
     */
    public static function commit(): bool {
        return self::getConnection()->commit();
    }

    /**
     * Transaction Geri Al
     */
    public static function rollBack(): bool {
        return self::getConnection()->rollBack();
    }

    /**
     * Otomatik artmayan PK sütunları için sonraki ID değerini hesaplar
     */
    public static function getNextId(string $table, string $idColumn): int {
        $val = self::fetchColumn("SELECT COALESCE(MAX([{$idColumn}]), 0) + 1 FROM [{$table}] WITH (UPDLOCK, HOLDLOCK)");
        return (int) $val;
    }

    /**
     * Ayarlar tablosundan bir anahtarın değerini çeker
     */
    public static function getSetting(string $key, string $default = ''): string {
        try {
            $val = self::fetchColumn("SELECT [Deger] FROM [Ayarlar] WHERE [Anahtar] = ?", [$key]);
            if ($val !== false && $val !== null) {
                return (string) $val;
            }
        } catch (Exception $e) {
            // Tablo yoksa varsayılanı kullan
        }
        return $default;
    }

    /**
     * Ayarlar tablosuna değer yazar veya günceller
     */
    public static function setSetting(string $key, string $value): bool {
        try {
            $exists = self::fetchColumn("SELECT COUNT(*) FROM [Ayarlar] WHERE [Anahtar] = ?", [$key]);
            if ($exists > 0) {
                return self::execute("UPDATE [Ayarlar] SET [Deger] = ? WHERE [Anahtar] = ?", [$value, $key]);
            } else {
                return self::execute("INSERT INTO [Ayarlar] ([Anahtar], [Deger]) VALUES (?, ?)", [$key, $value]);
            }
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * SistemAyarlari tablosundaki tüm işletme ayarlarını önbellekli olarak döner
     */
    public static function getAllSystemSettings(): array {
        if (self::$systemSettingsCache !== null) {
            return self::$systemSettingsCache;
        }
        $settings = [];
        try {
            $rows = self::query("SELECT [Anahtar], [Deger] FROM [SistemAyarlari]");
            foreach ($rows as $r) {
                $settings[(string)$r['Anahtar']] = (string)($r['Deger'] ?? '');
            }
        } catch (Exception $e) {
            // Tablo henüz oluşturulmadıysa boş dizi
        }
        self::$systemSettingsCache = $settings;
        return $settings;
    }

    /**
     * SistemAyarlari tablosundan tek bir anahtarın değerini çeker
     */
    public static function getSystemSetting(string $key, string $default = ''): string {
        $all = self::getAllSystemSettings();
        if (array_key_exists($key, $all) && $all[$key] !== '') {
            return $all[$key];
        }
        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /**
     * SistemAyarlari tablosuna değer yazar veya günceller
     */
    public static function setSystemSetting(string $key, string $value, ?string $aciklama = null): bool {
        try {
            $exists = (int)self::fetchColumn("SELECT COUNT(*) FROM [SistemAyarlari] WHERE [Anahtar] = ?", [$key]);
            if ($exists > 0) {
                if ($aciklama !== null) {
                    self::execute("UPDATE [SistemAyarlari] SET [Deger] = ?, [Aciklama] = ?, [GuncellemeZamani] = GETDATE() WHERE [Anahtar] = ?", [$value, $aciklama, $key]);
                } else {
                    self::execute("UPDATE [SistemAyarlari] SET [Deger] = ?, [GuncellemeZamani] = GETDATE() WHERE [Anahtar] = ?", [$value, $key]);
                }
            } else {
                self::execute("INSERT INTO [SistemAyarlari] ([Anahtar], [Deger], [Aciklama], [GuncellemeZamani]) VALUES (?, ?, ?, GETDATE())", [$key, $value, $aciklama]);
            }
            if (self::$systemSettingsCache === null) {
                self::$systemSettingsCache = [];
            }
            self::$systemSettingsCache[$key] = $value;
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
}

// Global kısayol fonksiyonları
function getDB(): PDO {
    return DB::getConnection();
}

function dbQuery(string $sql, array $params = []): array {
    return DB::query($sql, $params);
}

function dbFetch(string $sql, array $params = []): ?array {
    return DB::fetch($sql, $params);
}

function dbColumn(string $sql, array $params = []) {
    return DB::fetchColumn($sql, $params);
}

function dbExecute(string $sql, array $params = []): bool {
    return DB::execute($sql, $params);
}

function getNextId(string $table, string $idColumn): int {
    return DB::getNextId($table, $idColumn);
}

function getSetting(string $key, string $default = ''): string {
    return DB::getSetting($key, $default);
}

function setSetting(string $key, string $value): bool {
    return DB::setSetting($key, $value);
}

function getAllSystemSettings(): array {
    return DB::getAllSystemSettings();
}

function getSystemSetting(string $key, string $default = ''): string {
    return DB::getSystemSetting($key, $default);
}

function setSystemSetting(string $key, string $value, ?string $aciklama = null): bool {
    return DB::setSystemSetting($key, $value, $aciklama);
}

/**
 * Yerel CSS / JS / görsel dosyalarına filemtime() sürüm parametresi (?v=...) ekler
 */
function assetUrl(string $relPath, string $rootPath = './'): string {
    $cleanRel = ltrim(str_replace('\\', '/', $relPath), '/');
    $absPath = __DIR__ . '/../' . $cleanRel;
    $ver = is_file($absPath) ? (int)filemtime($absPath) : 1;
    return $rootPath . $cleanRel . '?v=' . $ver;
}

/**
 * Standart içecekler için tek tıkla seçilebilen hazır görsel kütüphanesi
 */
function getPresetDrinkImages(): array {
    return [
        ['key' => 'cay',          'label' => 'Çay',          'path' => 'assets/img/drinks/cay.svg'],
        ['key' => 'turk_kahvesi', 'label' => 'Türk Kahvesi', 'path' => 'assets/img/drinks/turk-kahvesi.svg'],
        ['key' => 'kola',         'label' => 'Kola',         'path' => 'assets/img/drinks/kola.svg'],
        ['key' => 'ayran',        'label' => 'Ayran',        'path' => 'assets/img/drinks/ayran.svg'],
        ['key' => 'su',           'label' => 'Su',           'path' => 'assets/img/drinks/su.svg'],
    ];
}

/**
 * Ürün görsel yolunu akıllı şekilde çözümler (Placeholder döndürmez)
 */
function getProductImageUrl(?string $gorselYolu, string $kategoriAdi = '', string $rootPath = './'): array {
    $path = trim((string) $gorselYolu);

    if (
        $path === '' ||
        stripos($path, 'default-food.svg') !== false ||
        stripos($path, 'default-drink.svg') !== false
    ) {
        return ['has_image' => false, 'src' => '', 'fallback' => ''];
    }

    if (preg_match('#^https?://#i', $path)) {
        return ['has_image' => true, 'src' => $path, 'fallback' => ''];
    }

    $cleanRel = ltrim(str_replace('\\', '/', $path), '/');
    $absPath = __DIR__ . '/../' . $cleanRel;
    if (is_file($absPath)) {
        return ['has_image' => true, 'src' => $rootPath . $cleanRel . '?v=' . (int)@filemtime($absPath), 'fallback' => ''];
    }

    return ['has_image' => false, 'src' => '', 'fallback' => ''];
}

/**
 * Masalar için hazır özellik etiketleri ve ikon eşlemeleri
 */
function getPresetTableTags(): array {
    return [
        'Prizli'          => 'bi-plug-fill',
        'Deniz Manzaralı' => 'bi-water',
        'Sessiz Köşe'     => 'bi-volume-down-fill',
        'Bahçe'           => 'bi-tree-fill',
        'Grup Masası'     => 'bi-people-fill',
    ];
}

/**
 * Virgülle ayrılmış masa özellik etiketlerini diziye çevirir
 */
function parseTableTags(?string $raw): array {
    $str = trim((string)$raw);
    if ($str === '') {
        return [];
    }
    $parts = array_map('trim', explode(',', $str));
    return array_values(array_unique(array_filter($parts, fn($v) => $v !== '')));
}

/**
 * Masa görsel yolunu çözümler (placeholder döndürmez)
 */
function getTableImageUrl(?string $gorselYolu, string $rootPath = './'): array {
    $path = trim((string)$gorselYolu);
    if ($path === '') {
        return ['has_image' => false, 'src' => ''];
    }
    if (preg_match('#^https?://#i', $path)) {
        return ['has_image' => true, 'src' => $path];
    }
    $cleanRel = ltrim(str_replace('\\', '/', $path), '/');
    $absPath = __DIR__ . '/../' . $cleanRel;
    if (is_file($absPath)) {
        return ['has_image' => true, 'src' => $rootPath . $cleanRel . '?v=' . (int)@filemtime($absPath)];
    }
    return ['has_image' => false, 'src' => ''];
}
