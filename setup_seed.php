<?php
/**
 * Veritabanı Başlangıç Verilerini Yükleme Scripti (Seeder)
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/auth.php';

$mevcutPersonel = 0;
try {
    $mevcutPersonel = (int) DB::fetchColumn("SELECT COUNT(*) FROM [Kullanıcılar]");
} catch (Exception $e) {
    $mevcutPersonel = 0;
}
if ($mevcutPersonel > 0 && !(isLoggedIn() && hasRole('Yönetici'))) {
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    die('403 Yetkisiz Erişim: Kurulum betiği yalnızca Yönetici oturumu ile çalıştırılabilir.');
}

header('Content-Type: text/html; charset=utf-8');

echo "<div style='font-family:Segoe UI, sans-serif; max-width:700px; margin:30px auto; padding:24px; border:1px solid #dee2e6; border-radius:12px; box-shadow:0 4px 12px rgba(0,0,0,0.05); background:#fff;'>";
echo "<h2 style='color:#0d6efd; margin-top:0;'>Restoran Veritabanı Kurulumu & Seeder</h2><hr>";

// 1. AYARLAR TABLOSU KONTROLÜ
try {
    DB::execute("
        IF NOT EXISTS (SELECT * FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = 'Ayarlar')
        BEGIN
            CREATE TABLE [Ayarlar] (
                [Anahtar] NVARCHAR(50) PRIMARY KEY,
                [Deger] NVARCHAR(255) NOT NULL
            );
            INSERT INTO [Ayarlar] ([Anahtar], [Deger]) VALUES ('isletme_modu', 'Garsonlu');
        END
    ");
    echo "<p style='color:#198754;'>✓ <strong>Ayarlar</strong> tablosu hazır (Varsayılan Mod: Garsonlu).</p>";
} catch (Exception $e) {
    echo "<p style='color:#dc3545;'>Ayarlar tablosu: " . htmlspecialchars($e->getMessage()) . "</p>";
}

// 2. KULLANICILAR TABLOSU KONTROLÜ
try {
    DB::execute("IF COL_LENGTH('dbo.Kullanıcılar', 'KullaniciAdi') IS NULL ALTER TABLE [dbo].[Kullanıcılar] ADD [KullaniciAdi] NVARCHAR(50) NULL;");
} catch (Exception $e) {
    // Kolon zaten varsa veya tablo henüz yoksa devam et
}

$userCount = (int) DB::fetchColumn("SELECT COUNT(*) FROM [Kullanıcılar]");
if ($userCount === 0) {
    $users = [
        ['KullaniciAdi' => 'admin',  'Ad' => 'Sistem', 'Soyad' => 'Yöneticisi', 'Şifre' => '1234', 'Rol' => 'Yönetici'],
        ['KullaniciAdi' => 'garson', 'Ad' => 'Ahmet',  'Soyad' => 'Yılmaz',     'Şifre' => '1234', 'Rol' => 'Garson'],
        ['KullaniciAdi' => 'mutfak', 'Ad' => 'Mehmet', 'Soyad' => 'Usta',       'Şifre' => '1234', 'Rol' => 'Mutfak'],
        ['KullaniciAdi' => 'kasa',   'Ad' => 'Ayşe',   'Soyad' => 'Demir',      'Şifre' => '1234', 'Rol' => 'Kasa'],
    ];

    foreach ($users as $u) {
        DB::execute("INSERT INTO [Kullanıcılar] ([KullaniciAdi], [Ad], [Soyad], [Şifre], [Rol]) VALUES (?, ?, ?, ?, ?)", [
            $u['KullaniciAdi'], $u['Ad'], $u['Soyad'], $u['Şifre'], $u['Rol']
        ]);
    }
    echo "<p style='color:#198754;'>✓ <strong>Kullanıcılar</strong> tablosuna varsayılan roller başarıyla eklendi.</p>";
} else {
    echo "<p style='color:#0d6efd;'>ℹ <strong>Kullanıcılar</strong> tablosunda {$userCount} kayıt mevcut.</p>";
}

// 3. MASALAR TABLOSU KONTROLÜ
$tableCount = (int) DB::fetchColumn("SELECT COUNT(*) FROM [Masalar]");
if ($tableCount === 0) {
    for ($i = 1; $i <= 5; $i++) {
        DB::execute("INSERT INTO [Masalar] ([MasaİD], [MasaNo], [Kapasite], [Durum]) VALUES (?, ?, ?, ?)", [
            $i, $i, 4, 'Boş'
        ]);
    }
    echo "<p style='color:#198754;'>✓ <strong>Masalar</strong> tablosuna 5 adet masa eklendi.</p>";
} else {
    echo "<p style='color:#0d6efd;'>ℹ <strong>Masalar</strong> tablosunda {$tableCount} kayıt mevcut.</p>";
}

// 4. KATEGORİLER TABLOSU — Mevcut + Yeni Kategoriler (Upsert Mantığı)
$allCategories = [
    [1, 'Çorbalar', 1],
    [2, 'Başlangıçlar', 2],
    [3, 'Salatalar', 3],
    [4, 'Pideler & Kebaplar', 4],
    [5, 'Ana Yemekler', 5],
    [6, 'Makarna & Burger', 6],
    [7, 'Soğuk İçecekler', 7],
    [8, 'Sıcak İçecekler', 8],
    [9, 'Tatlılar', 9],
];
$katEklenen = 0;
foreach ($allCategories as $c) {
    $exists = (int) DB::fetchColumn("SELECT COUNT(*) FROM [Kategoriler] WHERE [KategoriİD] = ? OR [KategoriAdi] = ?", [$c[0], $c[1]]);
    if ($exists === 0) {
        $nextKatId = DB::getNextId('Kategoriler', 'KategoriİD');
        DB::execute("INSERT INTO [Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo]) VALUES (?, ?, ?)", [$nextKatId, $c[1], $c[2]]);
        $katEklenen++;
    }
}
$topKat = (int) DB::fetchColumn("SELECT COUNT(*) FROM [Kategoriler]");
echo $katEklenen > 0
    ? "<p style='color:#198754;'>✓ <strong>Kategoriler</strong> tablosuna {$katEklenen} yeni kategori eklendi (Toplam: {$topKat}).</p>"
    : "<p style='color:#0d6efd;'>ℹ <strong>Kategoriler</strong> tablosunda {$topKat} kayıt mevcut, ekleme gerekmedi.</p>";

// 5. ÜRÜNLER TABLOSU — Mevcut + Yeni Ürünler (Upsert Mantığı)
$allProducts = [
    // Çorbalar (Kat:1)
    [1,  1, 'Mercimek Çorbası',     60.0,  25, 1],
    [2,  1, 'Ezogelin Çorbası',     65.0,  20, 1],
    [13, 1, 'Domates Çorbası',      55.0,  18, 1],
    [14, 1, 'Yayla Çorbası',        60.0,  15, 1],
    // Başlangıçlar (Kat:2)
    [15, 2, 'Sigara Böreği (4 Adet)', 85.0, 30, 1],
    [16, 2, 'Humus Tabağı',          70.0,  20, 1],
    [17, 2, 'Patlıcan Ezme',         65.0,  22, 1],
    // Salatalar (Kat:3)
    [18, 3, 'Çoban Salata',          60.0,  25, 1],
    [19, 3, 'Sezar Salata',          95.0,  15, 1],
    [20, 3, 'Mevsim Salata',         55.0,  20, 1],
    // Pideler & Kebaplar (Kat:4)
    [3,  4, 'Izgara Köfte',         220.0,  15, 1],
    [4,  4, 'Tavuk Şiş',           190.0,  12, 1],
    [5,  4, 'İskender Kebap',      260.0,  10, 1],
    [21, 4, 'Adana Kebap',         240.0,  12, 1],
    [22, 4, 'Kuşbaşılı Pide',      180.0,  14, 1],
    [23, 4, 'Kaşarlı Pide',        150.0,  18, 1],
    [24, 4, 'Lahmacun (2 Adet)',   120.0,  20, 1],
    // Ana Yemekler (Kat:5)
    [6,  5, 'Kuru Fasulye',        120.0,   0, 0],
    [25, 5, 'Hünkarbegendi',       195.0,  10, 1],
    [26, 5, 'Mantı Porsiyon',      160.0,  12, 1],
    [27, 5, 'Fırın Tavuk',         175.0,  14, 1],
    // Makarna & Burger (Kat:6)
    [28, 6, 'Bolonez Makarna',     140.0,  16, 1],
    [29, 6, 'Alfredo Makarna',     155.0,  14, 1],
    [30, 6, 'Klasik Burger',       170.0,  15, 1],
    [31, 6, 'Cheese Burger',       190.0,  13, 1],
    // Soğuk İçecekler (Kat:7)
    [7,  7, 'Ayran',                25.0,  50, 1],
    [8,  7, 'Kola',                 45.0,  40, 1],
    [9,  7, 'Su',                   15.0, 100, 1],
    [32, 7, 'Limonata',             40.0,  30, 1],
    [33, 7, 'Taze Portakal Suyu',   55.0,  20, 1],
    [34, 7, 'Meyveli Soda',         35.0,  35, 1],
    // Sıcak İçecekler (Kat:8)
    [10, 8, 'Çay',                  15.0, 100, 1],
    [35, 8, 'Türk Kahvesi',         45.0,  40, 1],
    [36, 8, 'Latte',                65.0,  25, 1],
    [37, 8, 'Cappuccino',           60.0,  25, 1],
    [38, 8, 'Sıcak Çikolata',       55.0,  20, 1],
    [39, 8, 'Bitki Çayı',           30.0,  40, 1],
    // Tatlılar (Kat:9)
    [11, 9, 'Fırın Sütlaç',         75.0,  10, 1],
    [12, 9, 'Künefe',               130.0,   8, 1],
    [40, 9, 'Trileçe',              80.0,  12, 1],
    [41, 9, 'Cheesecake',           95.0,  10, 1],
    [42, 9, 'Profiterol',           85.0,  14, 1],
];
$urunEklenen = 0;
foreach ($allProducts as $p) {
    $exists = (int) DB::fetchColumn("SELECT COUNT(*) FROM [Ürünler] WHERE [ÜrünİD] = ?", [$p[0]]);
    if ($exists === 0) {
        DB::execute("INSERT INTO [Ürünler] ([ÜrünİD], [KategoriİD], [ÜrünAdı], [Fiyat], [StokMiktarı], [AktifMi]) VALUES (?, ?, ?, ?, ?, ?)", $p);
        $urunEklenen++;
    }
}
$topUrun = (int) DB::fetchColumn("SELECT COUNT(*) FROM [Ürünler]");
echo $urunEklenen > 0
    ? "<p style='color:#198754;'>✓ <strong>Ürünler</strong> tablosuna {$urunEklenen} yeni ürün eklendi (Toplam: {$topUrun}).</p>"
    : "<p style='color:#0d6efd;'>ℹ <strong>Ürünler</strong> tablosunda {$topUrun} kayıt mevcut, ekleme gerekmedi.</p>";

echo "<hr><div style='display:flex;gap:12px;'>";
echo "<a href='index.php' style='padding:8px 16px;background:#0d6efd;color:#fff;text-decoration:none;border-radius:6px;'>Müşteri Menüsüne Git</a>";
echo "<a href='login.php' style='padding:8px 16px;background:#198754;color:#fff;text-decoration:none;border-radius:6px;'>Personel Girişine Git</a>";
echo "<a href='yonetici/index.php' style='padding:8px 16px;background:#dc3545;color:#fff;text-decoration:none;border-radius:6px;'>Yönetici Paneline Git</a>";
echo "</div>";
echo "</div>";
