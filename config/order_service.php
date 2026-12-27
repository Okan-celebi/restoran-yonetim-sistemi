<?php
/**
 * Sipariş Oluşturma, Hazırlık, İptal/İkram ve Tahsilat/Adisyon Servisi
 * Tüm finansal ve stok hesaplamaları için tek kaynak servis katmanı.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/auth.php';

/**
 * Ara toplam, indirim ve ödenen kapora parametrelerinden net tutar ve KDV kırılımını hesaplar.
 */
function calculateBillAmounts(float $araToplam, ?string $indirimTipi = null, float $indirimDegeri = 0.0, float $kaporaTutari = 0.0): array {
    $araToplam = max(0.0, round($araToplam, 2));
    $tip = in_array($indirimTipi, ['Yuzde', 'Tutar'], true) ? $indirimTipi : 'Yok';
    $deger = max(0.0, round($indirimDegeri, 2));
    $indirimTutari = 0.0;

    if ($tip === 'Yuzde') {
        $deger = min(100.0, $deger);
        $indirimTutari = round($araToplam * ($deger / 100.0), 2);
    } elseif ($tip === 'Tutar') {
        $deger = min($araToplam, $deger);
        $indirimTutari = $deger;
    } else {
        $deger = 0.0;
    }

    $indirimTutari = min($araToplam, max(0.0, $indirimTutari));
    $satisNetTutari = max(0.0, round($araToplam - $indirimTutari, 2));
    $kdvHaric = round($satisNetTutari / 1.10, 2);
    $kdvTutari = round($satisNetTutari - $kdvHaric, 2);

    $kapora = max(0.0, round($kaporaTutari, 2));
    $kaporaMahsup = min($satisNetTutari, $kapora);
    $odenecekKalanTutar = max(0.0, round($satisNetTutari - $kaporaMahsup, 2));

    return [
        'araToplam' => $araToplam,
        'indirimTipi' => $tip,
        'indirimDegeri' => $deger,
        'indirimTutari' => $indirimTutari,
        'satisNetTutari' => $satisNetTutari,
        'kaporaTutari' => $kapora,
        'kaporaMahsup' => $kaporaMahsup,
        'odenecekKalanTutar' => $odenecekKalanTutar,
        'netTutar' => $odenecekKalanTutar,
        'kdvHaric' => $kdvHaric,
        'kdvTutari' => $kdvTutari
    ];
}

/**
 * Adisyonun aktif kalemlerinden ara toplam, indirim, kapora mahsup ve net tutarı yeniden hesaplayıp günceller.
 */
function recalculateBillTotals(int $adisyonId, ?string $indirimTipi = null, ?float $indirimDegeri = null): array {
    $adisyon = dbFetch("SELECT [AdisyonİD], [IndirimTipi], [IndirimDegeri], COALESCE([KaporaTutari], 0) AS [KaporaTutari] FROM [Adisyonlar] WHERE [AdisyonİD] = ?", [$adisyonId]);
    if (!$adisyon) {
        return calculateBillAmounts(0.0);
    }

    $araToplam = (float) dbColumn("
        SELECT COALESCE(SUM([Adet] * [BirimFiyat]), 0)
        FROM [SiparişDetay]
        WHERE [AdisyonİD] = ? AND [SiparişDurumu] <> N'İptal'
    ", [$adisyonId]);

    $tip = $indirimTipi !== null ? $indirimTipi : ($adisyon['IndirimTipi'] ?? 'Yok');
    $deger = $indirimDegeri !== null ? $indirimDegeri : (float)($adisyon['IndirimDegeri'] ?? 0);
    $kapora = (float)($adisyon['KaporaTutari'] ?? 0);

    $hesap = calculateBillAmounts($araToplam, $tip, $deger, $kapora);

    DB::execute("
        UPDATE [Adisyonlar]
        SET [AraToplam] = ?,
            [IndirimTipi] = ?,
            [IndirimDegeri] = ?,
            [IndirimTutari] = ?,
            [ToplamTutar] = ?
        WHERE [AdisyonİD] = ?
    ", [
        $hesap['araToplam'],
        $hesap['indirimTipi'],
        $hesap['indirimDegeri'],
        $hesap['indirimTutari'],
        $hesap['netTutar'],
        $adisyonId
    ]);

    return $hesap;
}

/**
 * Sipariş Oluşturma (Transaction ile)
 */
function processOrder(int $masaId, array $cartItems, ?int $kullaniciId = null, ?string $siparisNotu = null): array {
    if ($masaId <= 0) {
        return ['success' => false, 'error' => 'Geçersiz masa seçimi.'];
    }

    if (empty($cartItems)) {
        return ['success' => false, 'error' => 'Sepetinizde ürün bulunmamaktadır.'];
    }

    // Geçerli kalemleri transaction başlatmadan önce doğrula (hayalet adisyon engelleyici)
    $validItems = [];
    foreach ($cartItems as $item) {
        $urunId = (int)($item['id'] ?? 0);
        $adet = (int)($item['quantity'] ?? 0);
        if ($urunId > 0 && $adet > 0) {
            $validItems[] = [
                'id' => $urunId,
                'quantity' => $adet,
                'note' => $item['note'] ?? null
            ];
        }
    }
    if (empty($validItems)) {
        return ['success' => false, 'error' => 'Sepetinizde geçerli miktarda (en az 1 adet) ürün bulunmamaktadır.'];
    }

    $masa = dbFetch("SELECT * FROM [Masalar] WHERE [MasaİD] = ? OR [MasaNo] = ?", [$masaId, $masaId]);
    if (!$masa) {
        return ['success' => false, 'error' => 'Belirtilen masa sistemde bulunamadı.'];
    }
    $gercekMasaId = (int)$masa['MasaİD'];

    // Kullanıcı ID doğrulaması
    $validUser = false;
    if ($kullaniciId && $kullaniciId > 0) {
        $uCheck = (int)dbColumn("SELECT COUNT(*) FROM [Kullanıcılar] WHERE [KullanıcıİD] = ?", [$kullaniciId]);
        if ($uCheck > 0) {
            $validUser = true;
        }
    }

    if (!$validUser) {
        $cur = currentUser();
        if ($cur && !empty($cur['id'])) {
            $curId = (int)$cur['id'];
            $uCheck = (int)dbColumn("SELECT COUNT(*) FROM [Kullanıcılar] WHERE [KullanıcıİD] = ?", [$curId]);
            if ($uCheck > 0) {
                $kullaniciId = $curId;
                $validUser = true;
            }
        }
    }

    if (!$validUser) {
        $defaultStaff = dbFetch("SELECT TOP 1 [KullanıcıİD] FROM [Kullanıcılar] ORDER BY [KullanıcıİD] ASC");
        $kullaniciId = $defaultStaff ? (int)($defaultStaff['KullanıcıİD'] ?? 3) : 3;
    }

    $globalNote = trim((string)$siparisNotu);
    if (mb_strlen($globalNote, 'UTF-8') > 240) {
        $globalNote = mb_substr($globalNote, 0, 240, 'UTF-8');
    }

    DB::beginTransaction();

    try {
        // 1. İlgili masada açık bir adisyon var mı kontrol et (kilitleyerek)
        $acikAdisyon = dbFetch("
            SELECT TOP 1 * FROM [Adisyonlar] WITH (UPDLOCK, HOLDLOCK)
            WHERE [MasaİD] = ? AND [Durum] = N'Açık'
            ORDER BY [AdisyonİD] DESC
        ", [$gercekMasaId]);

        $adisyonId = 0;

        if (!$acikAdisyon) {
            $adisyonId = getNextId('Adisyonlar', 'AdisyonİD');
            DB::execute("
                INSERT INTO [Adisyonlar]
                ([AdisyonİD], [MasaİD], [KullanıcıİD], [BaşlangıçZamanı], [AraToplam], [IndirimTipi], [IndirimDegeri], [IndirimTutari], [ToplamTutar], [ÖdemeTürü], [Durum])
                VALUES (?, ?, ?, GETDATE(), 0, N'Yok', 0, 0, 0, N'Bekliyor', N'Açık')
            ", [$adisyonId, $gercekMasaId, $kullaniciId]);

            DB::execute("UPDATE [Masalar] SET [Durum] = N'Dolu' WHERE [MasaİD] = ?", [$gercekMasaId]);
        } else {
            $adisyonId = (int)$acikAdisyon['AdisyonİD'];
        }

        $toplamEklenenTutar = 0.0;

        // 2. Her bir geçerli sepet kalemini işle
        foreach ($validItems as $item) {
            $urunId = (int)$item['id'];
            $adet = (int)$item['quantity'];

            $urun = dbFetch("SELECT * FROM [Ürünler] WITH (UPDLOCK, HOLDLOCK) WHERE [ÜrünİD] = ?", [$urunId]);
            if (!$urun) {
                throw new Exception("Siparişteki ürün (ID: {$urunId}) sistemde bulunamadı.");
            }

            $stok = (int)$urun['StokMiktarı'];
            $aktif = (int)$urun['AktifMi'];
            $urunAdi = $urun['ÜrünAdı'];

            if ($aktif === 0 || $stok <= 0) {
                throw new Exception("'{$urunAdi}' ürünü tükenmiştir, sipariş onaylanamaz.");
            }

            if ($adet > $stok) {
                throw new Exception("'{$urunAdi}' için yeterli stok bulunmuyor. Kalan stok: {$stok}, İstenen: {$adet}");
            }

            $itemNote = trim((string)($item['note'] ?? $globalNote));
            if (mb_strlen($itemNote, 'UTF-8') > 240) {
                $itemNote = mb_substr($itemNote, 0, 240, 'UTF-8');
            }

            $birimFiyat = (float)$urun['Fiyat'];
            $kalemTutar = $birimFiyat * $adet;
            $toplamEklenenTutar += $kalemTutar;

            $detayId = getNextId('SiparişDetay', 'SiparişDetayİD');
            DB::execute("
                INSERT INTO [SiparişDetay]
                ([SiparişDetayİD], [AdisyonİD], [ÜrünİD], [Adet], [BirimFiyat], [SiparişDurumu], [SiparisNotu], [OlusturmaZamani])
                VALUES (?, ?, ?, ?, ?, N'Hazırlanıyor', ?, GETDATE())
            ", [$detayId, $adisyonId, $urunId, $adet, $birimFiyat, $itemNote !== '' ? $itemNote : null]);

            // Stok düş ve sıfırlanırsa otomatik satış kilidi uygula (atomik)
            DB::execute("
                UPDATE [Ürünler]
                SET [StokMiktarı] = [StokMiktarı] - ?,
                    [AktifMi] = CASE WHEN ([StokMiktarı] - ?) <= 0 THEN 0 ELSE [AktifMi] END
                WHERE [ÜrünİD] = ?
            ", [$adet, $adet, $urunId]);
        }

        // 3. Adisyon ara toplam ve net toplamını güncelle
        recalculateBillTotals($adisyonId);

        DB::commit();

        return [
            'success' => true,
            'adisyonId' => $adisyonId,
            'eklenenTutar' => $toplamEklenenTutar,
            'masaNo' => $masa['MasaNo']
        ];
    } catch (Exception $e) {
        DB::rollBack();
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Garson Hızlı Tekrar Sipariş (+1)
 */
function repeatOrderItem(int $detayId, ?int $kullaniciId = null): array {
    if ($detayId <= 0) {
        return ['success' => false, 'error' => 'Geçersiz sipariş kalemi.'];
    }

    $row = dbFetch("
        SELECT sd.[ÜrünİD], a.[MasaİD]
        FROM [SiparişDetay] sd
        INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
        WHERE sd.[SiparişDetayİD] = ? AND a.[Durum] = N'Açık'
    ", [$detayId]);

    if (!$row) {
        return ['success' => false, 'error' => 'Açık adisyonda sipariş kalemi bulunamadı.'];
    }

    return processOrder((int)$row['MasaİD'], [['id' => (int)$row['ÜrünİD'], 'quantity' => 1]], $kullaniciId);
}

/**
 * Sipariş Kalemi İptal veya İkram İşlemi
 * - İptal ('Müşteri Vazgeçti', 'Hatalı Giriş'): Stoğu iade eder, kalemi İptal işaretler.
 * - İkram ('İkram'): Stoğu iade etmeden birim fiyatı 0 TL yapar.
 */
function cancelOrCompOrderItem(int $detayId, string $sebep): array {
    $validReasons = ['Müşteri Vazgeçti', 'Hatalı Giriş', 'İkram'];
    if ($detayId <= 0 || !in_array($sebep, $validReasons, true)) {
        return ['success' => false, 'error' => 'Geçersiz kalem veya sebep seçimi.'];
    }

    DB::beginTransaction();

    try {
        $kalem = dbFetch("
            SELECT sd.[SiparişDetayİD], sd.[AdisyonİD], sd.[ÜrünİD], sd.[Adet], sd.[SiparişDurumu], sd.[IptalSebebi],
                   u.[ÜrünAdı]
            FROM [SiparişDetay] sd
            INNER JOIN [Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
            INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
            WHERE sd.[SiparişDetayİD] = ? AND a.[Durum] = N'Açık'
        ", [$detayId]);

        if (!$kalem) {
            throw new Exception('Açık adisyonda işlem yapılacak kalem bulunamadı.');
        }

        if (($kalem['SiparişDurumu'] ?? '') === 'İptal') {
            throw new Exception('Bu kalem zaten iptal edilmiş.');
        }

        $adisyonId = (int)$kalem['AdisyonİD'];
        $urunId = (int)$kalem['ÜrünİD'];
        $adet = (int)$kalem['Adet'];
        $urunAdi = $kalem['ÜrünAdı'];

        if ($sebep === 'İkram') {
            DB::execute("
                UPDATE [SiparişDetay]
                SET [BirimFiyat] = 0, [IptalSebebi] = N'İkram'
                WHERE [SiparişDetayİD] = ?
            ", [$detayId]);
            $msg = "'{$urunAdi}' kalemi ikram olarak güncellendi (0,00 ₺).";
        } else {
            DB::execute("UPDATE [Ürünler] SET [StokMiktarı] = [StokMiktarı] + ? WHERE [ÜrünİD] = ?", [$adet, $urunId]);
            DB::execute("UPDATE [Ürünler] SET [AktifMi] = 1 WHERE [ÜrünİD] = ? AND [StokMiktarı] > 0", [$urunId]);
            DB::execute("
                UPDATE [SiparişDetay]
                SET [SiparişDurumu] = N'İptal', [IptalSebebi] = ?
                WHERE [SiparişDetayİD] = ?
            ", [$sebep, $detayId]);
            $msg = "'{$urunAdi}' kalemi iptal edildi ({$sebep}) ve stoğu iade edildi.";
        }

        recalculateBillTotals($adisyonId);
        DB::commit();

        return ['success' => true, 'message' => $msg];
    } catch (Exception $e) {
        DB::rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Mutfak / Garson Sipariş Durumu Güncelleme ("Hazırlanıyor" <-> "Hazır" -> "Teslim Edildi")
 */
function updateOrderItemStatus(int $detayId, string $newStatus): bool {
    if ($detayId <= 0 || !in_array($newStatus, ['Hazırlanıyor', 'Hazır', 'Teslim Edildi'], true)) {
        return false;
    }
    return DB::execute("UPDATE [SiparişDetay] SET [SiparişDurumu] = ? WHERE [SiparişDetayİD] = ? AND [SiparişDurumu] <> N'İptal'", [$newStatus, $detayId]);
}

/**
 * Garson Sipariş Teslim Onayı ("Teslim Edildi")
 */
function deliverOrderItem(int $detayId): bool {
    return updateOrderItemStatus($detayId, 'Teslim Edildi');
}

/**
 * Kasa Tahsilat ve Adisyon Kapatma (Transaction + İndirim desteği)
 */
function closeBill(int $adisyonId, string $odemeTuru, ?string $indirimTipi = null, ?float $indirimDegeri = null): array {
    if ($adisyonId <= 0) {
        return ['success' => false, 'error' => 'Geçersiz adisyon numarası.'];
    }

    if (!in_array($odemeTuru, ['Nakit', 'Kredi Kartı'], true)) {
        $odemeTuru = 'Nakit';
    }

    DB::beginTransaction();

    try {
        $adisyon = dbFetch("SELECT * FROM [Adisyonlar] WITH (UPDLOCK, HOLDLOCK) WHERE [AdisyonİD] = ? AND [Durum] = N'Açık'", [$adisyonId]);
        if (!$adisyon) {
            throw new Exception("Adisyon #{$adisyonId} bulunamadı veya zaten kapatılmış.");
        }

        $masaId = (int)$adisyon['MasaİD'];

        // 1. İndirim parametreleri gönderilmediyse mevcut (ör. %10 telafi) indirimi koru
        $useTip = $indirimTipi !== null ? $indirimTipi : ($adisyon['IndirimTipi'] ?? 'Yok');
        $useDeger = $indirimDegeri !== null ? $indirimDegeri : (float)($adisyon['IndirimDegeri'] ?? 0);
        $hesap = recalculateBillTotals($adisyonId, $useTip, $useDeger);

        // 2. Adisyonu "Kapandı" yap, KapanışZamanı ve ÖdemeTürü'nü güncelle
        DB::execute("
            UPDATE [Adisyonlar]
            SET [ÖdemeTürü] = ?, [Durum] = N'Kapandı', [KapanışZamanı] = GETDATE()
            WHERE [AdisyonİD] = ?
        ", [$odemeTuru, $adisyonId]);

        // 3. Kalan 'Hazırlanıyor' veya 'Hazır' kalemlerini 'Teslim Edildi' olarak kapat
        DB::execute("
            UPDATE [SiparişDetay]
            SET [SiparişDurumu] = N'Teslim Edildi'
            WHERE [AdisyonİD] = ? AND [SiparişDurumu] IN (N'Hazırlanıyor', N'Hazır')
        ", [$adisyonId]);

        // 4. İlgili masayı "Boş" olarak güncelle
        DB::execute("UPDATE [Masalar] SET [Durum] = N'Boş' WHERE [MasaİD] = ?", [$masaId]);

        // 5. Masaya ait bekleyen masa çağrılarını kapat
        try {
            DB::execute("
                UPDATE [MasaTalepleri]
                SET [Durum] = N'İlgilenildi', [KapanmaZamani] = GETDATE()
                WHERE [MasaİD] = ? AND [Durum] = N'Bekliyor'
            ", [$masaId]);
        } catch (Exception $ignored) {
        }

        $masaNo = dbColumn("SELECT [MasaNo] FROM [Masalar] WHERE [MasaİD] = ?", [$masaId]);

        DB::commit();

        return [
            'success' => true,
            'adisyonId' => $adisyonId,
            'masaNo' => $masaNo,
            'araToplam' => $hesap['araToplam'],
            'indirimTutari' => $hesap['indirimTutari'],
            'satisNetTutari' => $hesap['satisNetTutari'],
            'kaporaMahsup' => $hesap['kaporaMahsup'],
            'toplamTutar' => $hesap['odenecekKalanTutar'],
            'odemeTuru' => $odemeTuru
        ];
    } catch (Exception $e) {
        DB::rollBack();
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * Açık Adisyonu İptal Etme ve Stok İadesi (Transaction ile)
 */
function cancelBill(int $adisyonId): array {
    if ($adisyonId <= 0) {
        return ['success' => false, 'error' => 'Geçersiz adisyon numarası.'];
    }

    DB::beginTransaction();

    try {
        $adisyon = dbFetch("SELECT * FROM [Adisyonlar] WHERE [AdisyonİD] = ? AND [Durum] = N'Açık'", [$adisyonId]);
        if (!$adisyon) {
            throw new Exception("Adisyon #{$adisyonId} bulunamadı veya zaten kapatılmış.");
        }

        $masaId = (int)$adisyon['MasaİD'];

        $kalemler = dbQuery("SELECT [ÜrünİD], [Adet] FROM [SiparişDetay] WHERE [AdisyonİD] = ? AND [SiparişDurumu] <> N'İptal'", [$adisyonId]);
        foreach ($kalemler as $k) {
            $urunId = (int)$k['ÜrünİD'];
            $adet = (int)$k['Adet'];
            if ($urunId > 0 && $adet > 0) {
                DB::execute("UPDATE [Ürünler] SET [StokMiktarı] = [StokMiktarı] + ? WHERE [ÜrünİD] = ?", [$adet, $urunId]);
                DB::execute("UPDATE [Ürünler] SET [AktifMi] = 1 WHERE [ÜrünİD] = ? AND [StokMiktarı] > 0", [$urunId]);
            }
        }

        DB::execute("
            UPDATE [Adisyonlar]
            SET [Durum] = N'İptal', [ÖdemeTürü] = N'İptal', [KapanışZamanı] = GETDATE()
            WHERE [AdisyonİD] = ?
        ", [$adisyonId]);

        $kalanAcik = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [MasaİD] = ? AND [Durum] = N'Açık'", [$masaId]);
        if ($kalanAcik === 0) {
            DB::execute("UPDATE [Masalar] SET [Durum] = N'Boş' WHERE [MasaİD] = ?", [$masaId]);
        }

        DB::commit();
        return ['success' => true, 'adisyonId' => $adisyonId];
    } catch (Exception $e) {
        DB::rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Tekil Adisyon Fiş Verisi (adisyon_yazdir.php için tek kaynak)
 */
function getBillReceiptData(int $adisyonId): ?array {
    if ($adisyonId <= 0) {
        return null;
    }

    $adisyon = dbFetch("
        SELECT a.*, m.[MasaNo], k.[Ad] + ' ' + k.[Soyad] AS [PersonelAd]
        FROM [Adisyonlar] a
        INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
        LEFT JOIN [Kullanıcılar] k ON a.[KullanıcıİD] = k.[KullanıcıİD]
        WHERE a.[AdisyonİD] = ?
    ", [$adisyonId]);

    if (!$adisyon) {
        return null;
    }

    $kalemler = dbQuery("
        SELECT sd.[SiparişDetayİD], sd.[Adet], sd.[BirimFiyat], sd.[SiparişDurumu], sd.[IptalSebebi], sd.[SiparisNotu],
               (sd.[Adet] * sd.[BirimFiyat]) AS [KalemTutar], u.[ÜrünAdı]
        FROM [SiparişDetay] sd
        INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
        WHERE sd.[AdisyonİD] = ? AND sd.[SiparişDurumu] <> N'İptal'
        ORDER BY sd.[SiparişDetayİD] ASC
    ", [$adisyonId]);

    $kalemAraToplam = 0.0;
    foreach ($kalemler as $k) {
        $kalemAraToplam += (float)$k['KalemTutar'];
    }

    $araToplam = (float)($adisyon['AraToplam'] ?? 0) > 0 ? (float)$adisyon['AraToplam'] : $kalemAraToplam;
    $indTipi = (string)($adisyon['IndirimTipi'] ?? 'Yok');
    $indDegeri = (float)($adisyon['IndirimDegeri'] ?? 0);
    $kapora = (float)($adisyon['KaporaTutari'] ?? 0);

    // Eski kayıtlarda IndirimTipi NULL ama IndirimTutari > 0 ise tutar indirimini koru
    if (($indTipi === '' || $indTipi === 'Yok') && (float)($adisyon['IndirimTutari'] ?? 0) > 0) {
        $indTipi = 'Tutar';
        $indDegeri = (float)$adisyon['IndirimTutari'];
    }

    $hesap = calculateBillAmounts($araToplam, $indTipi, $indDegeri, $kapora);

    return [
        'adisyon' => $adisyon,
        'kalemler' => $kalemler,
        'araToplam' => $hesap['araToplam'],
        'indirimTipi' => $hesap['indirimTipi'],
        'indirimDegeri' => $hesap['indirimDegeri'],
        'indirimTutari' => $hesap['indirimTutari'],
        'satisNetTutari' => $hesap['satisNetTutari'],
        'kaporaTutari' => $hesap['kaporaTutari'],
        'kaporaMahsup' => $hesap['kaporaMahsup'],
        'odenecekKalanTutar' => $hesap['odenecekKalanTutar'],
        'netTutar' => $hesap['odenecekKalanTutar'],
        'kdvHaric' => $hesap['kdvHaric'],
        'kdvTutari' => $hesap['kdvTutari']
    ];
}

/**
 * Günlük Finansal Özet (z_raporu.php, yonetici/index.php ve export_csv.php için tek kaynak)
 * Net Ciro = SatisNetTutari = MAX(0, AraToplam - IndirimTutari)
 * Kasa Tahsilat = MAX(0, SatisNetTutari - KaporaMahsup)
 */
function getDailyFinancialSummary(?string $tarihYmd = null): array {
    $tarih = ($tarihYmd && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarihYmd)) ? $tarihYmd : date('Y-m-d');

    $applySql = "
        CROSS APPLY (
            SELECT CASE
                WHEN COALESCE(a.[AraToplam], 0) <= 0
                 AND COALESCE(a.[IndirimTutari], 0) <= 0
                 AND COALESCE(a.[KaporaTutari], 0) <= 0
                 AND COALESCE(a.[ToplamTutar], 0) > 0
                THEN COALESCE(a.[ToplamTutar], 0)
                ELSE COALESCE(a.[AraToplam], 0)
            END AS [Brut]
        ) b
        CROSS APPLY (
            SELECT CASE
                WHEN COALESCE(a.[IndirimTutari], 0) > b.[Brut] THEN b.[Brut]
                WHEN COALESCE(a.[IndirimTutari], 0) > 0 THEN COALESCE(a.[IndirimTutari], 0)
                ELSE 0
            END AS [Ind]
        ) i
        CROSS APPLY (
            SELECT ROUND(b.[Brut] - i.[Ind], 2) AS [SatisNet]
        ) sn
        CROSS APPLY (
            SELECT CASE
                WHEN COALESCE(a.[KaporaTutari], 0) <= 0 THEN 0
                WHEN COALESCE(a.[KaporaTutari], 0) < sn.[SatisNet] THEN ROUND(COALESCE(a.[KaporaTutari], 0), 2)
                ELSE sn.[SatisNet]
            END AS [KaporaMahsup]
        ) km
        CROSS APPLY (
            SELECT ROUND(sn.[SatisNet] - km.[KaporaMahsup], 2) AS [KasaTahsilat]
        ) kt
    ";

    $ozet = dbFetch("
        SELECT
            COUNT(*) AS [KapananAdet],
            COALESCE(SUM(b.[Brut]), 0) AS [BrutToplam],
            COALESCE(SUM(i.[Ind]), 0) AS [ToplamIndirim],
            COALESCE(SUM(sn.[SatisNet]), 0) AS [NetCiro],
            COALESCE(SUM(km.[KaporaMahsup]), 0) AS [ToplamKapora],
            COALESCE(SUM(kt.[KasaTahsilat]), 0) AS [ToplamKasaTahsilat],
            COALESCE(AVG(CAST(sn.[SatisNet] AS FLOAT)), 0) AS [OrtalamaNetTutar]
        FROM [Adisyonlar] a
        {$applySql}
        WHERE a.[Durum] = N'Kapandı'
          AND CONVERT(DATE, COALESCE(a.[KapanışZamanı], a.[BaşlangıçZamanı])) = CONVERT(DATE, ?)
    ", [$tarih]);

    $odemeDagilimi = dbQuery("
        SELECT
            COALESCE(a.[ÖdemeTürü], N'Belirtilmedi') AS [OdemeTuru],
            COUNT(*) AS [Adet],
            COALESCE(SUM(kt.[KasaTahsilat]), 0) AS [Tutar]
        FROM [Adisyonlar] a
        {$applySql}
        WHERE a.[Durum] = N'Kapandı'
          AND CONVERT(DATE, COALESCE(a.[KapanışZamanı], a.[BaşlangıçZamanı])) = CONVERT(DATE, ?)
        GROUP BY COALESCE(a.[ÖdemeTürü], N'Belirtilmedi')
        ORDER BY SUM(kt.[KasaTahsilat]) DESC
    ", [$tarih]);

    $iptalOzet = dbFetch("
        SELECT COUNT(*) AS [IptalAdet], COALESCE(SUM(COALESCE([AraToplam], [ToplamTutar], 0)), 0) AS [IptalTutar]
        FROM [Adisyonlar]
        WHERE [Durum] = N'İptal'
          AND CONVERT(DATE, COALESCE([KapanışZamanı], [BaşlangıçZamanı])) = CONVERT(DATE, ?)
    ", [$tarih]);

    $acikOzet = dbFetch("
        SELECT COUNT(*) AS [AcikAdet], COALESCE(SUM(COALESCE([ToplamTutar], 0)), 0) AS [AcikTutar]
        FROM [Adisyonlar]
        WHERE [Durum] = N'Açık'
    ");

    $gununAdisyonlari = dbQuery("
        SELECT a.[AdisyonİD],
               b.[Brut] AS [AraToplam],
               i.[Ind] AS [IndirimTutari],
               sn.[SatisNet] AS [SatisNetTutari],
               km.[KaporaMahsup] AS [KaporaMahsup],
               kt.[KasaTahsilat] AS [NetTutar],
               a.[ÖdemeTürü],
               CONVERT(VARCHAR(5), COALESCE(a.[KapanışZamanı], a.[BaşlangıçZamanı]), 108) AS [Saat],
               m.[MasaNo]
        FROM [Adisyonlar] a
        INNER JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
        {$applySql}
        WHERE a.[Durum] = N'Kapandı'
          AND CONVERT(DATE, COALESCE(a.[KapanışZamanı], a.[BaşlangıçZamanı])) = CONVERT(DATE, ?)
        ORDER BY a.[AdisyonİD] DESC
    ", [$tarih]);

    return [
        'tarih' => $tarih,
        'kapananAdet' => (int)($ozet['KapananAdet'] ?? 0),
        'brutToplam' => (float)($ozet['BrutToplam'] ?? 0),
        'toplamIndirim' => (float)($ozet['ToplamIndirim'] ?? 0),
        'netCiro' => (float)($ozet['NetCiro'] ?? 0),
        'toplamKapora' => (float)($ozet['ToplamKapora'] ?? 0),
        'toplamKasaTahsilat' => (float)($ozet['ToplamKasaTahsilat'] ?? 0),
        'ortalamaNetTutar' => (float)($ozet['OrtalamaNetTutar'] ?? 0),
        'odemeDagilimi' => $odemeDagilimi,
        'iptalAdet' => (int)($iptalOzet['IptalAdet'] ?? 0),
        'iptalTutar' => (float)($iptalOzet['IptalTutar'] ?? 0),
        'acikAdet' => (int)($acikOzet['AcikAdet'] ?? 0),
        'acikTutar' => (float)($acikOzet['AcikTutar'] ?? 0),
        'gununAdisyonlari' => $gununAdisyonlari
    ];
}

/* ============================================================================
   AKILLI REZERVASYON, STOK AYIRTMA VE CHECK-IN SERVİSİ (ADIM 4)
   ============================================================================ */

function getLastReservationTimeSlot(string $acilis, string $kapanis, int $bufferMinutes = 60): string {
    $toMin = function (string $hhmm): int {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        return ($h * 60) + $m;
    };
    $a = preg_match('/^\d{2}:\d{2}$/', $acilis) ? $toMin($acilis) : 540;
    $k = preg_match('/^\d{2}:\d{2}$/', $kapanis) ? $toMin($kapanis) : 1380;
    $last = max($a, $k - max(0, $bufferMinutes));
    return sprintf('%02d:%02d', intdiv($last, 60), $last % 60);
}

/**
 * Seçilen saatin işletme çalışma saatleri (AcilisSaati - KapanisSaati ve opsiyonel kapanış tamponu) içinde olup olmadığını kontrol eder.
 */
function isTimeWithinWorkingHours(string $saat, string $acilis, string $kapanis, int $closingBufferMinutes = 0): bool {
    if (!preg_match('/^\d{2}:\d{2}$/', $saat)) {
        return false;
    }
    $toMin = function (string $hhmm): int {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        return ($h * 60) + $m;
    };
    $t = $toMin($saat);
    $a = preg_match('/^\d{2}:\d{2}$/', $acilis) ? $toMin($acilis) : 540;
    $k = preg_match('/^\d{2}:\d{2}$/', $kapanis) ? $toMin($kapanis) : 1380;
    $effectiveK = max($a, $k - max(0, $closingBufferMinutes));
    if ($k >= $a) {
        return ($t >= $a && $t <= $effectiveK);
    }
    return ($t >= $a || $t <= $effectiveK);
}

/**
 * Rezervasyon saatinden 15 dakikadan fazla geçmiş Aktif kayıtları otomatik 'Gelmedi' yapar
 * ve ayrılan ön sipariş stoklarını satışa iade eder.
 */
function expireOverdueReservations(): int {
    $overdue = dbQuery("
        SELECT [RezervasyonİD]
        FROM [Rezervasyonlar]
        WHERE [Durum] = N'Aktif'
          AND [RezervasyonZamani] < DATEADD(MINUTE, -15, GETDATE())
    ");
    if (empty($overdue)) {
        return 0;
    }
    $count = 0;
    foreach ($overdue as $row) {
        $res = cancelReservation((int)$row['RezervasyonİD'], 'Gelmedi');
        if (!empty($res['success'])) {
            $count++;
        }
    }
    return $count;
}

/**
 * Seçilen tarih, saat ve kişi sayısı için tüm masaların müsaitlik ve çakışma riskini hesaplar.
 */
function getTablesAvailabilityForSlot(string $tarih, string $saat, int $kisiSayisi = 2): array {
    $validDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih) ? $tarih : date('Y-m-d');
    $validTime = preg_match('/^\d{2}:\d{2}$/', $saat) ? $saat : '19:00';
    $slotDatetime = "{$validDate} {$validTime}:00";
    $slotTs = strtotime($slotDatetime);
    $nowTs = time();
    $isNearTodaySlot = ($validDate === date('Y-m-d')) && ($slotTs !== false) && ($slotTs >= ($nowTs - 3600)) && ($slotTs <= ($nowTs + 7200));

    $masalar = dbQuery("
        SELECT m.*,
               (
                   SELECT COUNT(*)
                   FROM [Rezervasyonlar] r
                   WHERE r.[MasaİD] = m.[MasaİD]
                     AND r.[Durum] = N'Aktif'
                     AND ABS(DATEDIFF(MINUTE, r.[RezervasyonZamani], CONVERT(DATETIME, ?, 120))) < 90
               ) AS [SaatCakismaSayisi]
        FROM [Masalar] m
        ORDER BY m.[MasaNo] ASC
    ", [$slotDatetime]);

    foreach ($masalar as &$m) {
        $suAnDolu = $isNearTodaySlot && (($m['Durum'] ?? 'Boş') === 'Dolu');
        $saatCakismasi = ((int)($m['SaatCakismaSayisi'] ?? 0) > 0);
        $kapasiteYeterli = ((int)$m['Kapasite'] >= max(1, $kisiSayisi));
        $riskliMi = ($suAnDolu || $saatCakismasi);

        $m['SuAnDolu'] = $suAnDolu;
        $m['SaatCakismasi'] = $saatCakismasi;
        $m['KapasiteYeterli'] = $kapasiteYeterli;
        $m['RiskliMi'] = $riskliMi;
        $m['EtiketListesi'] = parseTableTags($m['OzellikEtiketleri'] ?? '');
    }
    unset($m);

    return $masalar;
}

/**
 * Benzersiz 6 haneli rezervasyon kodu üretir.
 */
function generateUniqueReservationCode(): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $len = strlen($chars);
    for ($attempt = 0; $attempt < 20; $attempt++) {
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $chars[random_int(0, $len - 1)];
        }
        $exists = (int) dbColumn("SELECT COUNT(*) FROM [Rezervasyonlar] WHERE [RezervasyonKodu] = ?", [$code]);
        if ($exists === 0) {
            return $code;
        }
    }
    return strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
}

/**
 * Rezervasyon oluşturur; ön sipariş varsa pişirmeden (mutfağa düşmeden) ürün stoklarını ayırır.
 */
function createReservation(array $payload): array {
    $adSoyad = trim((string)($payload['ad_soyad'] ?? ''));
    $telefon = trim((string)($payload['telefon'] ?? ''));
    $kisiSayisi = max(1, (int)($payload['kisi_sayisi'] ?? 2));
    $tarih = trim((string)($payload['tarih'] ?? ''));
    $saat = trim((string)($payload['saat'] ?? ''));
    $secimModu = (($payload['secim_modu'] ?? '') === 'OtomatikAtama') ? 'OtomatikAtama' : 'MasaSecimli';
    $seciliMasaId = (int)($payload['masa_id'] ?? 0);
    $alternatifKabul = !empty($payload['alternatif_kabul']);
    $kaporaOnay = !empty($payload['kapora_onay']);
    $musteriNotu = trim((string)($payload['musteri_notu'] ?? ''));
    $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];

    if ($adSoyad === '' || mb_strlen($adSoyad, 'UTF-8') < 2) {
        return ['success' => false, 'error' => 'Lütfen ad ve soyadınızı giriniz.'];
    }

    $digits = preg_replace('/\D+/', '', $telefon);
    if (strlen($digits) < 10) {
        return ['success' => false, 'error' => 'Lütfen geçerli bir telefon numarası giriniz (en az 10 rakam).'];
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih)) {
        return ['success' => false, 'error' => 'Geçerli bir rezervasyon tarihi seçiniz.'];
    }

    $acilis = getSystemSetting('AcilisSaati', '09:00');
    $kapanis = getSystemSetting('KapanisSaati', '23:00');
    $sonRezSaati = getLastReservationTimeSlot($acilis, $kapanis, 60);
    if (!isTimeWithinWorkingHours($saat, $acilis, $kapanis, 60)) {
        return ['success' => false, 'error' => "Rezervasyon saati işletme saatleri ve 60 dk kapanış tamponu ({$acilis} - {$sonRezSaati}) içinde olmalıdır."];
    }

    $rezTs = strtotime("{$tarih} {$saat}:00");
    if ($rezTs === false || $rezTs < (time() - 300)) {
        return ['success' => false, 'error' => 'Geçmiş bir tarih veya saate rezervasyon oluşturulamaz.'];
    }

    if (!$kaporaOnay) {
        return ['success' => false, 'error' => 'Rezervasyonu tamamlamak için kapora ve 15 dakikalık opsiyon kuralını onaylamalısınız.'];
    }

    expireOverdueReservations();

    $masalar = getTablesAvailabilityForSlot($tarih, $saat, $kisiSayisi);
    $hedefMasa = null;

    if ($secimModu === 'OtomatikAtama') {
        $uygunlar = array_values(array_filter($masalar, function ($m) {
            return $m['KapasiteYeterli'] && !$m['SaatCakismasi'];
        }));
        if (empty($uygunlar)) {
            return ['success' => false, 'error' => 'Seçtiğiniz tarih, saat ve kişi sayısına uygun müsait masa bulunamadı.'];
        }
        usort($uygunlar, function ($a, $b) {
            if ($a['SuAnDolu'] !== $b['SuAnDolu']) {
                return $a['SuAnDolu'] ? 1 : -1;
            }
            if ((int)$a['Kapasite'] !== (int)$b['Kapasite']) {
                return (int)$a['Kapasite'] <=> (int)$b['Kapasite'];
            }
            return (int)$a['MasaNo'] <=> (int)$b['MasaNo'];
        });
        $hedefMasa = $uygunlar[0];
        if ($hedefMasa['SuAnDolu']) {
            $alternatifKabul = true;
        }
    } else {
        if ($seciliMasaId <= 0) {
            return ['success' => false, 'error' => 'Lütfen listeden bir masa seçiniz veya "İlk Boş Masaya Rezervasyon Yap" seçeneğini kullanınız.'];
        }
        foreach ($masalar as $m) {
            if ((int)$m['MasaİD'] === $seciliMasaId) {
                $hedefMasa = $m;
                break;
            }
        }
        if (!$hedefMasa) {
            return ['success' => false, 'error' => 'Seçilen masa sistemde bulunamadı.'];
        }
        if (!$hedefMasa['KapasiteYeterli']) {
            return ['success' => false, 'error' => "Masa {$hedefMasa['MasaNo']} kapasitesi ({$hedefMasa['Kapasite']} kişi) seçtiğiniz kişi sayısı ({$kisiSayisi}) için yetersizdir."];
        }
        if ($hedefMasa['SaatCakismasi']) {
            return ['success' => false, 'error' => "Masa {$hedefMasa['MasaNo']} için seçtiğiniz saat aralığında (±90 dk) zaten aktif bir rezervasyon bulunmaktadır. Lütfen başka bir masa seçiniz veya 'İlk Boş Masaya Rezervasyon Yap' seçeneğini kullanınız."];
        }
        if ($hedefMasa['SuAnDolu'] && !$alternatifKabul) {
            return ['success' => false, 'error' => "Masa {$hedefMasa['MasaNo']} seçtiğiniz saatte dolu olabilir. Devam etmek için alternatif masa ve %10 telafi indirimi onay kutusunu işaretleyiniz."];
        }
    }

    $kaporaTutari = max(0.0, (float)getSystemSetting('VarsayilanKapora', '100'));
    $kod = generateUniqueReservationCode();
    $slotDatetime = "{$tarih} {$saat}:00";
    if (mb_strlen($musteriNotu, 'UTF-8') > 240) {
        $musteriNotu = mb_substr($musteriNotu, 0, 240, 'UTF-8');
    }

    DB::beginTransaction();
    try {
        // Transaction içinde saat çakışmasını kilitleyip tekrar doğrula
        $cakisanSayisi = (int) dbColumn("
            SELECT COUNT(*)
            FROM [Rezervasyonlar] WITH (UPDLOCK, HOLDLOCK)
            WHERE [MasaİD] = ?
              AND [Durum] = N'Aktif'
              AND ABS(DATEDIFF(MINUTE, [RezervasyonZamani], CONVERT(DATETIME, ?, 120))) < 90
        ", [(int)$hedefMasa['MasaİD'], $slotDatetime]);
        if ($cakisanSayisi > 0) {
            throw new Exception("Masa {$hedefMasa['MasaNo']} seçtiğiniz saat aralığında az önce başka bir misafir tarafından rezerve edildi. Lütfen başka bir masa seçiniz.");
        }
        DB::execute("
            INSERT INTO [Rezervasyonlar] (
                [RezervasyonKodu], [MasaİD], [MusteriAdSoyad], [Telefon], [KisiSayisi],
                [RezervasyonTarihi], [RezervasyonSaati], [RezervasyonZamani],
                [SecimModu], [AlternatifKabul], [TelafiIndirimiUygulandi],
                [KaporaTutari], [KaporaOnay], [MusteriNotu], [Durum], [StokIadeEdildi], [OlusturmaZamani]
            ) VALUES (
                ?, ?, ?, ?, ?,
                CONVERT(DATE, ?), ?, CONVERT(DATETIME, ?, 120),
                ?, ?, 0,
                ?, 1, ?, N'Aktif', 0, GETDATE()
            )
        ", [
            $kod,
            (int)$hedefMasa['MasaİD'],
            mb_substr($adSoyad, 0, 120, 'UTF-8'),
            mb_substr($telefon, 0, 30, 'UTF-8'),
            $kisiSayisi,
            $tarih,
            $saat,
            $slotDatetime,
            $secimModu,
            $alternatifKabul ? 1 : 0,
            $kaporaTutari,
            $musteriNotu !== '' ? $musteriNotu : null
        ]);

        $rezId = (int) dbColumn("SELECT [RezervasyonİD] FROM [Rezervasyonlar] WHERE [RezervasyonKodu] = ?", [$kod]);
        if ($rezId <= 0) {
            throw new Exception('Rezervasyon kaydı oluşturulamadı.');
        }

        $onSiparisToplam = 0.0;
        $onSiparisAdet = 0;

        foreach ($items as $item) {
            $urunId = (int)($item['id'] ?? 0);
            $adet = (int)($item['quantity'] ?? 0);
            if ($urunId <= 0 || $adet <= 0) {
                continue;
            }

            $urun = dbFetch("SELECT [ÜrünİD], [ÜrünAdı], [Fiyat], [StokMiktarı], [AktifMi] FROM [Ürünler] WITH (UPDLOCK, HOLDLOCK) WHERE [ÜrünİD] = ?", [$urunId]);
            if (!$urun) {
                throw new Exception("Ön siparişteki ürün (ID: {$urunId}) bulunamadı.");
            }
            $stok = (int)$urun['StokMiktarı'];
            $aktif = (int)$urun['AktifMi'];
            if ($aktif === 0 || $stok <= 0) {
                throw new Exception("'{$urun['ÜrünAdı']}' tükenmiştir, rezerve edilemez.");
            }
            if ($adet > $stok) {
                throw new Exception("'{$urun['ÜrünAdı']}' için yeterli stok yok (Kalan: {$stok}, İstenen: {$adet}).");
            }

            $fiyat = (float)$urun['Fiyat'];
            $onSiparisToplam += ($fiyat * $adet);
            $onSiparisAdet += $adet;

            // Pişirmeden stok ayır: RezervasyonKalemleri'ne yaz ve stoktan düş (SiparişDetay'a EKLEME)
            DB::execute("
                INSERT INTO [RezervasyonKalemleri] ([RezervasyonİD], [ÜrünİD], [Adet], [BirimFiyat], [KalemNotu])
                VALUES (?, ?, ?, ?, NULL)
            ", [$rezId, $urunId, $adet, $fiyat]);

            DB::execute("
                UPDATE [Ürünler]
                SET [StokMiktarı] = [StokMiktarı] - ?,
                    [AktifMi] = CASE WHEN ([StokMiktarı] - ?) <= 0 THEN 0 ELSE [AktifMi] END
                WHERE [ÜrünİD] = ?
            ", [$adet, $adet, $urunId]);
        }

        DB::commit();
        return [
            'success' => true,
            'rezervasyonId' => $rezId,
            'kod' => $kod,
            'masaNo' => (int)$hedefMasa['MasaNo'],
            'kaporaTutari' => $kaporaTutari,
            'onSiparisToplam' => $onSiparisToplam,
            'onSiparisAdet' => $onSiparisAdet
        ];
    } catch (Exception $e) {
        DB::rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Rezervasyonu iptal eder veya Gelmedi işaretler; ayrılan ürün stoklarını SQL Transaction ile satışa iade eder.
 */
function cancelReservation(int $rezervasyonId, string $yeniDurum = 'İptal'): array {
    if ($rezervasyonId <= 0 || !in_array($yeniDurum, ['İptal', 'Gelmedi'], true)) {
        return ['success' => false, 'error' => 'Geçersiz rezervasyon veya durum parametresi.'];
    }

    DB::beginTransaction();
    try {
        $rez = dbFetch("SELECT * FROM [Rezervasyonlar] WITH (UPDLOCK, HOLDLOCK) WHERE [RezervasyonİD] = ?", [$rezervasyonId]);
        if (!$rez) {
            throw new Exception('Rezervasyon kaydı bulunamadı.');
        }
        if (($rez['Durum'] ?? '') !== 'Aktif') {
            throw new Exception("Bu rezervasyon zaten '{$rez['Durum']}' durumunda.");
        }

        $iadeEdilenAdet = 0;
        if ((int)($rez['StokIadeEdildi'] ?? 0) === 0) {
            $kalemler = dbQuery("SELECT [ÜrünİD], [Adet] FROM [RezervasyonKalemleri] WHERE [RezervasyonİD] = ?", [$rezervasyonId]);
            foreach ($kalemler as $k) {
                $uid = (int)$k['ÜrünİD'];
                $adet = (int)$k['Adet'];
                if ($uid > 0 && $adet > 0) {
                    dbFetch("SELECT [ÜrünİD] FROM [Ürünler] WITH (UPDLOCK, HOLDLOCK) WHERE [ÜrünİD] = ?", [$uid]);
                    DB::execute("
                        UPDATE [Ürünler]
                        SET [StokMiktarı] = [StokMiktarı] + ?,
                            [AktifMi] = CASE WHEN ([StokMiktarı] + ?) > 0 THEN 1 ELSE [AktifMi] END
                        WHERE [ÜrünİD] = ?
                    ", [$adet, $adet, $uid]);
                    $iadeEdilenAdet += $adet;
                }
            }
        }

        DB::execute("
            UPDATE [Rezervasyonlar]
            SET [Durum] = ?, [StokIadeEdildi] = 1, [IptalZamani] = GETDATE()
            WHERE [RezervasyonİD] = ?
        ", [$yeniDurum, $rezervasyonId]);

        DB::commit();
        return [
            'success' => true,
            'kod' => $rez['RezervasyonKodu'],
            'durum' => $yeniDurum,
            'iadeEdilenAdet' => $iadeEdilenAdet
        ];
    } catch (Exception $e) {
        DB::rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Garson Check-in: Masayı açar (veya asıl masa doluysa alternatif boş masaya +%10 telafi indirimi ile açar),
 * ödenen kaporayı hesaptan düşer ve rezerve edilen yemekleri o an Mutfak ekranına iletir.
 */
function checkinReservation(int $rezervasyonId, ?int $alternatifMasaId = null, ?int $kullaniciId = null, bool $kaporaDogrulandi = true): array {
    if ($rezervasyonId <= 0) {
        return ['success' => false, 'error' => 'Geçersiz rezervasyon seçimi.'];
    }

    if (!$kullaniciId || $kullaniciId <= 0) {
        $cur = currentUser();
        $kullaniciId = $cur && !empty($cur['id']) ? (int)$cur['id'] : 0;
    }
    if ($kullaniciId <= 0 || (int)dbColumn("SELECT COUNT(*) FROM [Kullanıcılar] WHERE [KullanıcıİD] = ?", [$kullaniciId]) === 0) {
        $firstStaff = dbFetch("SELECT TOP 1 [KullanıcıİD] FROM [Kullanıcılar] ORDER BY [KullanıcıİD] ASC");
        $kullaniciId = $firstStaff ? (int)$firstStaff['KullanıcıİD'] : 1;
    }

    DB::beginTransaction();
    try {
        $rez = dbFetch("SELECT * FROM [Rezervasyonlar] WITH (UPDLOCK, HOLDLOCK) WHERE [RezervasyonİD] = ?", [$rezervasyonId]);
        if (!$rez) {
            throw new Exception('Rezervasyon kaydı bulunamadı.');
        }
        if (($rez['Durum'] ?? '') !== 'Aktif') {
            throw new Exception("Bu rezervasyon '{$rez['Durum']}' durumunda olduğu için check-in yapılamaz.");
        }

        $asilMasaId = (int)$rez['MasaİD'];
        $asilMasa = dbFetch("SELECT * FROM [Masalar] WHERE [MasaİD] = ?", [$asilMasaId]);
        if (!$asilMasa) {
            throw new Exception('Rezervasyonun kayıtlı masası bulunamadı.');
        }

        $asilMasaAcik = (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [MasaİD] = ? AND [Durum] = N'Açık'", [$asilMasaId]);
        $asilMasaMusait = (($asilMasa['Durum'] ?? '') !== 'Dolu' && $asilMasaAcik === 0);

        $hedefMasa = null;
        $telafiIndirimi = false;

        if ($asilMasaMusait && (!$alternatifMasaId || $alternatifMasaId === $asilMasaId)) {
            $hedefMasa = $asilMasa;
        } else {
            // Asıl masa doluysa veya alternatif seçildiyse boş alternatif masa bul ve %10 telafi uygula
            if ($alternatifMasaId && $alternatifMasaId > 0 && $alternatifMasaId !== $asilMasaId) {
                $alt = dbFetch("SELECT * FROM [Masalar] WHERE [MasaİD] = ?", [$alternatifMasaId]);
                $altAcik = $alt ? (int) dbColumn("SELECT COUNT(*) FROM [Adisyonlar] WHERE [MasaİD] = ? AND [Durum] = N'Açık'", [$alternatifMasaId]) : 1;
                if (!$alt || ($alt['Durum'] ?? '') === 'Dolu' || $altAcik > 0) {
                    throw new Exception('Seçilen alternatif masa şu anda dolu. Lütfen başka bir boş masa seçiniz.');
                }
                $hedefMasa = $alt;
            } else {
                $kisi = (int)$rez['KisiSayisi'];
                $bosMasa = dbFetch("
                    SELECT TOP 1 m.*
                    FROM [Masalar] m
                    WHERE m.[Durum] <> N'Dolu'
                      AND NOT EXISTS (SELECT 1 FROM [Adisyonlar] a WHERE a.[MasaİD] = m.[MasaİD] AND a.[Durum] = N'Açık')
                    ORDER BY CASE WHEN m.[Kapasite] >= ? THEN 0 ELSE 1 END ASC, m.[Kapasite] ASC, m.[MasaNo] ASC
                ", [$kisi]);
                if (!$bosMasa) {
                    throw new Exception("Masa {$asilMasa['MasaNo']} hâlâ dolu ve şu anda boş alternatif masa bulunmuyor.");
                }
                $hedefMasa = $bosMasa;
            }
            $telafiIndirimi = true;
        }

        $atananMasaId = (int)$hedefMasa['MasaİD'];
        $atananMasaNo = (int)$hedefMasa['MasaNo'];
        $kapora = $kaporaDogrulandi ? max(0.0, (float)($rez['KaporaTutari'] ?? 0)) : 0.0;
        $indirimTipi = $telafiIndirimi ? 'Yuzde' : 'Yok';
        $indirimDegeri = $telafiIndirimi ? 10.0 : 0.0;

        $adisyonId = getNextId('Adisyonlar', 'AdisyonİD');
        DB::execute("
            INSERT INTO [Adisyonlar] (
                [AdisyonİD], [MasaİD], [KullanıcıİD], [BaşlangıçZamanı],
                [AraToplam], [IndirimTipi], [IndirimDegeri], [IndirimTutari], [KaporaTutari], [RezervasyonİD],
                [ToplamTutar], [ÖdemeTürü], [Durum]
            ) VALUES (
                ?, ?, ?, GETDATE(),
                0, ?, ?, 0, ?, ?,
                0, N'Bekliyor', N'Açık'
            )
        ", [$adisyonId, $atananMasaId, $kullaniciId, $indirimTipi, $indirimDegeri, $kapora, $rezervasyonId]);

        DB::execute("UPDATE [Masalar] SET [Durum] = N'Dolu' WHERE [MasaİD] = ?", [$atananMasaId]);

        // Rezerve edilmiş ön sipariş ürünlerini şimdi mutfağa (SiparişDetay) gönder (stok zaten ayrılmıştı)
        $kalemler = dbQuery("SELECT * FROM [RezervasyonKalemleri] WHERE [RezervasyonİD] = ? ORDER BY [KalemİD] ASC", [$rezervasyonId]);
        $mutfakKalemSayisi = 0;
        $rezNot = 'Rezervasyon #' . $rez['RezervasyonKodu'];
        foreach ($kalemler as $k) {
            $detayId = getNextId('SiparişDetay', 'SiparişDetayİD');
            $notMetni = trim((string)($k['KalemNotu'] ?? ''));
            $sonNot = $notMetni !== '' ? ($rezNot . ' - ' . $notMetni) : $rezNot;
            DB::execute("
                INSERT INTO [SiparişDetay] ([SiparişDetayİD], [AdisyonİD], [ÜrünİD], [Adet], [BirimFiyat], [SiparişDurumu], [SiparisNotu], [OlusturmaZamani])
                VALUES (?, ?, ?, ?, ?, N'Hazırlanıyor', ?, GETDATE())
            ", [$detayId, $adisyonId, (int)$k['ÜrünİD'], (int)$k['Adet'], (float)$k['BirimFiyat'], mb_substr($sonNot, 0, 240, 'UTF-8')]);
            $mutfakKalemSayisi++;
        }

        recalculateBillTotals($adisyonId, $indirimTipi, $indirimDegeri);

        DB::execute("
            UPDATE [Rezervasyonlar]
            SET [Durum] = N'Tamamlandı',
                [AtananMasaİD] = ?,
                [AdisyonİD] = ?,
                [TelafiIndirimiUygulandi] = ?,
                [CheckInZamani] = GETDATE()
            WHERE [RezervasyonİD] = ?
        ", [$atananMasaId, $adisyonId, $telafiIndirimi ? 1 : 0, $rezervasyonId]);

        DB::commit();
        return [
            'success' => true,
            'kod' => $rez['RezervasyonKodu'],
            'adisyonId' => $adisyonId,
            'masaId' => $atananMasaId,
            'masaNo' => $atananMasaNo,
            'asilMasaNo' => (int)$asilMasa['MasaNo'],
            'telafiIndirimi' => $telafiIndirimi,
            'kaporaTutari' => $kapora,
            'mutfakKalemSayisi' => $mutfakKalemSayisi
        ];
    } catch (Exception $e) {
        DB::rollBack();
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Kod veya telefon ile rezervasyon detayı + kalemlerini getirir.
 */
function getReservationWithItemsByCode(string $kod): ?array {
    $clean = strtoupper(trim($kod));
    if ($clean === '') {
        return null;
    }
    $rez = dbFetch("
        SELECT r.*, m.[MasaNo], m.[Kapasite], m.[OzellikEtiketleri], m.[MasaGorseli],
               am.[MasaNo] AS [AtananMasaNo]
        FROM [Rezervasyonlar] r
        INNER JOIN [Masalar] m ON r.[MasaİD] = m.[MasaİD]
        LEFT JOIN [Masalar] am ON r.[AtananMasaİD] = am.[MasaİD]
        WHERE r.[RezervasyonKodu] = ?
    ", [$clean]);
    if (!$rez) {
        return null;
    }
    $rez['Kalemler'] = dbQuery("
        SELECT rk.*, u.[ÜrünAdı], (rk.[Adet] * rk.[BirimFiyat]) AS [KalemTutar]
        FROM [RezervasyonKalemleri] rk
        INNER JOIN [Ürünler] u ON rk.[ÜrünİD] = u.[ÜrünİD]
        WHERE rk.[RezervasyonİD] = ?
        ORDER BY rk.[KalemİD] ASC
    ", [(int)$rez['RezervasyonİD']]);
    return $rez;
}

/**
 * Garson / Personel ekranı için aktif rezervasyonları kalemleriyle birlikte getirir.
 */
function getActiveReservationsForStaff(): array {
    $rows = dbQuery("
        SELECT r.[RezervasyonİD], r.[RezervasyonKodu], r.[MasaİD], r.[MusteriAdSoyad], r.[Telefon],
               r.[KisiSayisi], CONVERT(VARCHAR(10), r.[RezervasyonTarihi], 120) AS [Tarih],
               r.[RezervasyonSaati], r.[SecimModu], r.[AlternatifKabul], r.[KaporaTutari], r.[MusteriNotu], r.[Durum],
               DATEDIFF(MINUTE, GETDATE(), r.[RezervasyonZamani]) AS [KalanDakika],
               m.[MasaNo], m.[Durum] AS [MasaDurumu]
        FROM [Rezervasyonlar] r
        INNER JOIN [Masalar] m ON r.[MasaİD] = m.[MasaİD]
        WHERE r.[Durum] = N'Aktif'
        ORDER BY r.[RezervasyonZamani] ASC, r.[RezervasyonİD] ASC
    ");
    if (empty($rows)) {
        return [];
    }
    $ids = array_column($rows, 'RezervasyonİD');
    $ph = implode(',', array_fill(0, count($ids), '?'));
    $kalemRows = dbQuery("
        SELECT rk.[RezervasyonİD], rk.[Adet], rk.[BirimFiyat], u.[ÜrünAdı]
        FROM [RezervasyonKalemleri] rk
        INNER JOIN [Ürünler] u ON rk.[ÜrünİD] = u.[ÜrünİD]
        WHERE rk.[RezervasyonİD] IN ({$ph})
        ORDER BY rk.[KalemİD] ASC
    ", $ids);
    $map = [];
    foreach ($kalemRows as $kr) {
        $map[(int)$kr['RezervasyonİD']][] = $kr;
    }
    foreach ($rows as &$r) {
        $r['Kalemler'] = $map[(int)$r['RezervasyonİD']] ?? [];
    }
    unset($r);
    return $rows;
}
