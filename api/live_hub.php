<?php
/**
 * Canlı İletişim, Masa Çağrıları ve Personel Paneli AJAX Endpoint (JSON)
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/order_service.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$action = $_REQUEST['action'] ?? '';

function jsonResponse(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function requireStaffJson(array $roles): array {
    if (!isLoggedIn() || !hasRole($roles)) {
        jsonResponse(['success' => false, 'error' => 'Yetkisiz erişim.'], 403);
    }
    return currentUser();
}

try {
    // 1. MÜŞTERİ MASA TALEBİ OLUŞTURMA (Garson Çağır / Hesap İste - 30 sn spam engeli)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create_table_request') {
        $masaParam = (int)($_POST['masa_id'] ?? 0);
        $masaNoParam = (int)($_POST['masa_no'] ?? 0);
        $talepTuru = trim($_POST['talep_turu'] ?? '');

        if (!in_array($talepTuru, ['Garson Çağır', 'Hesap İste'], true)) {
            jsonResponse(['success' => false, 'error' => 'Geçersiz talep türü.'], 400);
        }

        $masa = dbFetch("SELECT TOP 1 * FROM [Masalar] WHERE [MasaİD] = ? OR [MasaNo] = ?", [$masaParam, $masaNoParam > 0 ? $masaNoParam : $masaParam]);
        if (!$masa) {
            jsonResponse(['success' => false, 'error' => 'Masa bulunamadı.'], 404);
        }

        $gercekMasaId = (int)$masa['MasaİD'];
        $gercekMasaNo = (int)$masa['MasaNo'];

        if ($talepTuru === 'Hesap İste') {
            $acikAdisyonVar = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [MasaİD] = ? AND [Durum] = N'Açık'", [$gercekMasaId]);
            if ($acikAdisyonVar === 0) {
                jsonResponse([
                    'success' => false,
                    'error' => "Masa {$gercekMasaNo} için açık bir adisyon bulunmadığından hesap istenemez."
                ], 400);
            }
        }

        $sonTalep = dbFetch("
            SELECT TOP 1 [TalepİD], DATEDIFF(SECOND, [OlusturmaZamani], GETDATE()) AS [GecenSn]
            FROM [MasaTalepleri]
            WHERE [MasaİD] = ? AND [TalepTuru] = ? AND [OlusturmaZamani] >= DATEADD(SECOND, -30, GETDATE())
            ORDER BY [TalepİD] DESC
        ", [$gercekMasaId, $talepTuru]);

        if ($sonTalep) {
            $gecen = (int)$sonTalep['GecenSn'];
            $kalan = max(1, 30 - $gecen);
            jsonResponse([
                'success' => false,
                'cooldown' => true,
                'remaining' => $kalan,
                'error' => "Masa {$gercekMasaNo} için '{$talepTuru}' talebi az önce iletildi. Lütfen {$kalan} saniye bekleyin."
            ]);
        }

        DB::execute("
            INSERT INTO [MasaTalepleri] ([MasaİD], [MasaNo], [TalepTuru], [Durum], [OlusturmaZamani])
            VALUES (?, ?, ?, N'Bekliyor', GETDATE())
        ", [$gercekMasaId, $gercekMasaNo, $talepTuru]);

        $newId = (int) dbColumn("SELECT TOP 1 [TalepİD] FROM [MasaTalepleri] WHERE [MasaİD] = ? ORDER BY [TalepİD] DESC", [$gercekMasaId]);

        jsonResponse([
            'success' => true,
            'talepId' => $newId,
            'message' => "Masa {$gercekMasaNo} için '{$talepTuru}' talebiniz ekibimize iletildi."
        ]);
    }

    // 1B. MÜŞTERİ CANLI SİPARİŞ DURUMU (Yalnızca aktif açık adisyon)
    if ($action === 'customer_order_status') {
        $masaId = (int)($_GET['masa_id'] ?? 0);
        if ($masaId <= 0) {
            jsonResponse(['success' => true, 'items' => []]);
        }
        $items = dbQuery("
            SELECT sd.[SiparişDetayİD], sd.[Adet], sd.[SiparişDurumu], u.[ÜrünAdı]
            FROM [SiparişDetay] sd
            INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
            INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
            WHERE a.[MasaİD] = ? AND a.[Durum] = N'Açık' AND sd.[SiparişDurumu] <> N'İptal'
            ORDER BY sd.[SiparişDetayİD] DESC
        ", [$masaId]);
        jsonResponse(['success' => true, 'items' => $items]);
    }

    // 2. PERSONEL MASA TALEBİNİ KAPATMA (İlgilenildi / Kapat)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'resolve_table_request') {
        $user = requireStaffJson(['Garson', 'Kasa', 'Yönetici']);
        $talepId = (int)($_POST['talep_id'] ?? 0);
        if ($talepId <= 0) {
            jsonResponse(['success' => false, 'error' => 'Geçersiz talep ID.'], 400);
        }

        DB::execute("
            UPDATE [MasaTalepleri]
            SET [Durum] = N'İlgilenildi', [KapanmaZamani] = GETDATE(), [KapatanKullaniciID] = ?
            WHERE [TalepİD] = ?
        ", [(int)$user['id'], $talepId]);

        jsonResponse(['success' => true, 'talepId' => $talepId]);
    }

    // 3. EKİP DUYURUSU / HIZLI NOT YAYINLAMA
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'post_announcement') {
        $user = requireStaffJson(['Mutfak', 'Garson', 'Kasa', 'Yönetici']);
        $mesaj = trim($_POST['mesaj'] ?? '');
        if ($mesaj === '') {
            jsonResponse(['success' => false, 'error' => 'Duyuru mesajı boş bırakılamaz.'], 400);
        }
        if (mb_strlen($mesaj, 'UTF-8') > 240) {
            $mesaj = mb_substr($mesaj, 0, 240, 'UTF-8');
        }

        DB::execute("UPDATE [EkipDuyurulari] SET [AktifMi] = 0 WHERE [AktifMi] = 1");
        DB::execute("
            INSERT INTO [EkipDuyurulari] ([Mesaj], [GonderenAd], [GonderenRol], [AktifMi], [OlusturmaZamani])
            VALUES (?, ?, ?, 1, GETDATE())
        ", [$mesaj, (string)$user['tam_ad'], (string)$user['rol']]);

        $duyuru = dbFetch("SELECT TOP 1 [DuyuruİD], [Mesaj], [GonderenAd], [GonderenRol], CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat] FROM [EkipDuyurulari] WHERE [AktifMi] = 1 ORDER BY [DuyuruİD] DESC");
        jsonResponse(['success' => true, 'duyuru' => $duyuru]);
    }

    // 4. EKİP DUYURUSUNU TEMİZLEME
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'clear_announcement') {
        requireStaffJson(['Mutfak', 'Garson', 'Kasa', 'Yönetici']);
        DB::execute("UPDATE [EkipDuyurulari] SET [AktifMi] = 0 WHERE [AktifMi] = 1");
        jsonResponse(['success' => true]);
    }

    // 4B. MUTFAK HIZLI STOK KİLİDİ AÇ / KAPAT
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'kitchen_toggle_stock') {
        requireStaffJson(['Mutfak', 'Yönetici']);
        $urunId = (int)($_POST['urun_id'] ?? 0);
        $targetAktif = (int)($_POST['aktif_mi'] ?? 0);
        $ekStok = max(0, (int)($_POST['stok_miktari'] ?? 10));

        if ($urunId <= 0) {
            jsonResponse(['success' => false, 'error' => 'Geçersiz ürün.'], 400);
        }

        $urun = dbFetch("SELECT [ÜrünİD], [ÜrünAdı], [StokMiktarı], [AktifMi] FROM [Ürünler] WHERE [ÜrünİD] = ?", [$urunId]);
        if (!$urun) {
            jsonResponse(['success' => false, 'error' => 'Ürün bulunamadı.'], 404);
        }

        if ($targetAktif === 0) {
            DB::execute("UPDATE [Ürünler] SET [AktifMi] = 0 WHERE [ÜrünİD] = ?", [$urunId]);
            $yeniStok = (int)$urun['StokMiktarı'];
            $yeniAktif = 0;
        } else {
            $yeniStok = ((int)$urun['StokMiktarı'] <= 0) ? max(1, $ekStok) : (int)$urun['StokMiktarı'];
            DB::execute("UPDATE [Ürünler] SET [AktifMi] = 1, [StokMiktarı] = ? WHERE [ÜrünİD] = ?", [$yeniStok, $urunId]);
            $yeniAktif = 1;
        }

        jsonResponse([
            'success' => true,
            'urunId' => $urunId,
            'urunAdi' => $urun['ÜrünAdı'],
            'aktifMi' => $yeniAktif,
            'stokMiktar' => $yeniStok
        ]);
    }

    // 4C. YALNIZCA ÜST BAR BİLDİRİM ZİLİ İÇİN BEKLEYEN ÇAĞRILAR
    if ($action === 'poll_calls') {
        requireStaffJson(['Garson', 'Kasa', 'Yönetici']);
        $talepler = dbQuery("
            SELECT [TalepİD], [MasaİD], [MasaNo], [TalepTuru], [Durum],
                   CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat]
            FROM [MasaTalepleri]
            WHERE [Durum] = N'Bekliyor'
            ORDER BY [TalepİD] DESC
        ");
        jsonResponse([
            'success' => true,
            'talepler' => $talepler,
            'talepSayisi' => count($talepler)
        ]);
    }

    // 5. CANLI PANEL SORGULAMA (POLLING)
    if ($action === 'poll') {
        $panel = $_GET['panel'] ?? '';
        $allowedByPanel = [
            'mutfak' => ['Mutfak', 'Yönetici'],
            'garson' => ['Garson', 'Yönetici'],
            'kasa'   => ['Kasa', 'Yönetici']
        ];
        if (!isset($allowedByPanel[$panel])) {
            jsonResponse(['success' => false, 'error' => 'Geçersiz panel parametresi.'], 400);
        }
        requireStaffJson($allowedByPanel[$panel]);

        $duyuru = dbFetch("
            SELECT TOP 1 [DuyuruİD], [Mesaj], [GonderenAd], [GonderenRol], CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat]
            FROM [EkipDuyurulari]
            WHERE [AktifMi] = 1
            ORDER BY [DuyuruİD] DESC
        ");

        $talepler = dbQuery("
            SELECT [TalepİD], [MasaİD], [MasaNo], [TalepTuru], [Durum],
                   CONVERT(VARCHAR(8), [OlusturmaZamani], 108) AS [Saat]
            FROM [MasaTalepleri]
            WHERE [Durum] = N'Bekliyor'
            ORDER BY [TalepİD] DESC
        ");

        $payload = [
            'success' => true,
            'serverTime' => date('H:i:s'),
            'duyuru' => $duyuru,
            'talepler' => $talepler,
            'talepSayisi' => count($talepler)
        ];

        if ($panel === 'mutfak') {
            $filter = $_GET['filter'] ?? 'active';
            $sql = "
                SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[Adet], sd.[SiparişDurumu], sd.[SiparisNotu],
                       u.[ÜrünAdı], k.[KategoriAdi], m.[MasaNo],
                       CONVERT(VARCHAR(8), COALESCE(sd.[OlusturmaZamani], a.[BaşlangıçZamanı]), 108) AS [Saat],
                       DATEDIFF(SECOND, COALESCE(sd.[OlusturmaZamani], a.[BaşlangıçZamanı]), GETDATE()) AS [GecenSaniye]
                FROM [SiparişDetay] sd
                INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
                INNER JOIN [Kategoriler] k ON u.[KategoriİD] = k.[KategoriİD]
                INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
                INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
                WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] <> N'İptal'
            ";
            if ($filter === 'active') {
                $sql .= " AND sd.[SiparişDurumu] = N'Hazırlanıyor'";
            } elseif ($filter === 'ready') {
                $sql .= " AND sd.[SiparişDurumu] = N'Hazır'";
            }
            $sql .= " ORDER BY sd.[SiparişDetayİD] ASC";

            $payload['siparisler'] = dbQuery($sql);
            $payload['bekleyenSayisi'] = (int) dbColumn("SELECT COUNT(*) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazırlanıyor'");
            $payload['hazirSayisi'] = (int) dbColumn("SELECT COUNT(*) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazır'");
            $payload['toplamAcikKalem'] = (int) dbColumn("SELECT COUNT(*) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] <> N'İptal'");
            $payload['maxBekleyenId'] = (int) dbColumn("SELECT COALESCE(MAX(sd.[SiparişDetayİD]), 0) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazırlanıyor'");
        } elseif ($panel === 'garson') {
            expireOverdueReservations();
            $masaNo = (int)($_GET['masa'] ?? 1);
            $hazirlar = dbQuery("
                SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[Adet], u.[ÜrünAdı], m.[MasaNo]
                FROM [SiparişDetay] sd
                INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
                INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
                INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
                WHERE a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazır'
                ORDER BY sd.[SiparişDetayİD] ASC
            ");
            $masalar = dbQuery("
                SELECT m.[MasaİD], m.[MasaNo], m.[Kapasite], m.[Durum],
                       (SELECT TOP 1 a.[AdisyonİD] FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikAdisyonId],
                       (SELECT COALESCE(SUM(a.[ToplamTutar]), 0) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık') AS [GuncelAdisyonTutari],
                       (SELECT TOP 1 COALESCE(a.[KaporaTutari], 0) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikKaporaTutari],
                       (SELECT TOP 1 COALESCE(a.[IndirimTipi], N'Yok') FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikIndirimTipi],
                       (SELECT TOP 1 COALESCE(a.[IndirimDegeri], 0) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikIndirimDegeri],
                       (SELECT TOP 1 DATEDIFF(MINUTE, a.[BaşlangıçZamanı], GETDATE()) FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' ORDER BY a.[AdisyonİD] DESC) AS [AcikDakika],
                       (SELECT COUNT(*) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık' AND sd.[SiparişDurumu] = N'Hazır') AS [HazirAdet],
                       (SELECT COUNT(*) FROM [MasaTalepleri] mt WHERE mt.[MasaİD] = m.[MasaİD] AND mt.[Durum] = N'Bekliyor' AND mt.[TalepTuru] = N'Hesap İste') AS [HesapIstiyor],
                       (SELECT TOP 1 r.[RezervasyonSaati] FROM [Rezervasyonlar] r WHERE r.[MasaİD] = m.[MasaİD] AND r.[Durum] = N'Aktif' AND DATEDIFF(MINUTE, GETDATE(), r.[RezervasyonZamani]) BETWEEN -15 AND 90 ORDER BY r.[RezervasyonZamani] ASC) AS [YaklasanRezSaati]
                FROM [Masalar] m
                ORDER BY m.[MasaNo] ASC
            ");

            $seciliAdisyonId = 0;
            $seciliTutar = 0;
            $seciliKapora = 0;
            $seciliIndirimTipi = 'Yok';
            $seciliIndirimDegeri = 0;
            foreach ($masalar as $m) {
                if ((int)$m['MasaNo'] === $masaNo || (int)$m['MasaİD'] === $masaNo) {
                    $seciliAdisyonId = (int)($m['AcikAdisyonId'] ?? 0);
                    $seciliTutar = (float)($m['GuncelAdisyonTutari'] ?? 0);
                    $seciliKapora = (float)($m['AcikKaporaTutari'] ?? 0);
                    $seciliIndirimTipi = (string)($m['AcikIndirimTipi'] ?? 'Yok');
                    $seciliIndirimDegeri = (float)($m['AcikIndirimDegeri'] ?? 0);
                    break;
                }
            }

            $kalemler = [];
            if ($seciliAdisyonId > 0) {
                $kalemler = dbQuery("
                    SELECT sd.[SiparişDetayİD], sd.[Adet], sd.[BirimFiyat], sd.[SiparişDurumu], sd.[IptalSebebi], sd.[SiparisNotu],
                           u.[ÜrünAdı], (sd.[Adet] * sd.[BirimFiyat]) AS [KalemTutar]
                    FROM [SiparişDetay] sd
                    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
                    WHERE sd.[AdisyonİD] = ?
                    ORDER BY sd.[SiparişDetayİD] ASC
                ", [$seciliAdisyonId]);
            }

            $payload['hazirBildirimler'] = $hazirlar;
            $payload['masalar'] = $masalar;
            $payload['seciliAdisyonId'] = $seciliAdisyonId;
            $payload['seciliTutar'] = $seciliTutar;
            $payload['seciliKapora'] = $seciliKapora;
            $payload['seciliIndirimTipi'] = $seciliIndirimTipi;
            $payload['seciliIndirimDegeri'] = $seciliIndirimDegeri;
            $payload['seciliMasaKalemleri'] = $kalemler;
            $payload['aktifRezervasyonlar'] = getActiveReservationsForStaff();
        } elseif ($panel === 'kasa') {
            $acikAdisyonlar = dbQuery("
                SELECT a.[AdisyonİD], a.[MasaİD],
                       CASE WHEN COALESCE(a.[AraToplam], 0) > 0 THEN a.[AraToplam] ELSE COALESCE(a.[ToplamTutar], 0) END AS [AraToplam],
                       COALESCE(a.[IndirimTipi], N'Yok') AS [IndirimTipi],
                       COALESCE(a.[IndirimDegeri], 0) AS [IndirimDegeri],
                       COALESCE(a.[IndirimTutari], 0) AS [IndirimTutari],
                       COALESCE(a.[KaporaTutari], 0) AS [KaporaTutari],
                       COALESCE(r.[TelafiIndirimiUygulandi], 0) AS [TelafiIndirimi],
                       a.[ToplamTutar], a.[Durum],
                       CONVERT(VARCHAR(8), a.[BaşlangıçZamanı], 108) AS [Saat],
                       m.[MasaNo], k.[Ad] + ' ' + k.[Soyad] AS [PersonelAd]
                FROM [Adisyonlar] a
                INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
                LEFT JOIN [Kullanıcılar] k ON a.[KullanıcıİD] = k.[KullanıcıİD]
                LEFT JOIN [Rezervasyonlar] r ON a.[RezervasyonİD] = r.[RezervasyonİD]
                WHERE a.[Durum] = N'Açık'
                ORDER BY a.[AdisyonİD] DESC
            ");

            $detayMap = [];
            $toplamAcikTutar = 0.0;
            if (!empty($acikAdisyonlar)) {
                $ids = array_column($acikAdisyonlar, 'AdisyonİD');
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $detayRows = dbQuery("
                    SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[Adet], sd.[BirimFiyat], sd.[SiparişDurumu], sd.[IptalSebebi],
                           u.[ÜrünAdı], (sd.[Adet] * sd.[BirimFiyat]) AS [KalemTutar]
                    FROM [SiparişDetay] sd
                    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
                    WHERE sd.[AdisyonİD] IN ({$ph}) AND sd.[SiparişDurumu] <> N'İptal'
                    ORDER BY sd.[SiparişDetayİD] ASC
                ", $ids);
                foreach ($detayRows as $d) {
                    $detayMap[$d['AdisyonİD']][] = $d;
                }
                foreach ($acikAdisyonlar as &$a) {
                    $toplamAcikTutar += (float)$a['ToplamTutar'];
                    $a['Kalemler'] = $detayMap[$a['AdisyonİD']] ?? [];
                }
                unset($a);
            }

            $sonKapananlar = dbQuery("
                SELECT TOP 5 a.[AdisyonİD], CONVERT(VARCHAR(16), COALESCE(a.[KapanışZamanı], a.[BaşlangıçZamanı]), 104) + ' ' + CONVERT(VARCHAR(5), COALESCE(a.[KapanışZamanı], a.[BaşlangıçZamanı]), 108) AS [TarihSaat],
                       a.[ToplamTutar], a.[ÖdemeTürü], m.[MasaNo]
                FROM [Adisyonlar] a
                INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
                WHERE a.[Durum] = N'Kapandı'
                ORDER BY a.[AdisyonİD] DESC
            ");

            $maxSiparisId = (int) dbColumn("SELECT COALESCE(MAX(sd.[SiparişDetayİD]), 0) FROM [SiparişDetay] sd INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD] WHERE a.[Durum] = N'Açık'");

            $payload['acikAdisyonlar'] = $acikAdisyonlar;
            $payload['acikAdisyonSayisi'] = count($acikAdisyonlar);
            $payload['toplamAcikTutar'] = $toplamAcikTutar;
            $payload['aktifMod'] = getSetting('isletme_modu', 'Garsonlu');
            $payload['sonKapananlar'] = $sonKapananlar;
            $payload['maxSiparisId'] = $maxSiparisId;
        }

        jsonResponse($payload);
    }

    jsonResponse(['success' => false, 'error' => 'Bilinmeyen işlem.'], 400);
} catch (Exception $e) {
    jsonResponse(['success' => false, 'error' => $e->getMessage()], 500);
}
