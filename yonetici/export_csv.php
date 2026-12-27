<?php
/**
 * Yönetici - Satış ve Adisyon Verilerini Türkçe Excel Uyumlu CSV Olarak İndirme
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/auth.php';

requireAuth(['Yönetici']);

$rows = dbQuery("
    SELECT a.[AdisyonİD],
           m.[MasaNo],
           COALESCE(k.[Ad] + ' ' + k.[Soyad], N'-') AS [Personel],
           CONVERT(VARCHAR(19), a.[BaşlangıçZamanı], 120) AS [AcilisZamani],
           CASE WHEN a.[KapanışZamanı] IS NOT NULL THEN CONVERT(VARCHAR(19), a.[KapanışZamanı], 120) ELSE N'' END AS [KapanisZamani],
           a.[Durum],
           COALESCE(a.[ÖdemeTürü], N'-') AS [OdemeTuru],
           b.[Brut] AS [AraToplam],
           i.[Ind] AS [IndirimTutari],
           sn.[SatisNet] AS [NetCiro],
           km.[KaporaMahsup] AS [Kapora],
           kt.[KasaTahsilat] AS [KasaTahsilat]
    FROM [Adisyonlar] a
    LEFT JOIN [Masalar] m ON a.[MasaİD] = m.[MasaİD]
    LEFT JOIN [Kullanıcılar] k ON a.[KullanıcıİD] = k.[KullanıcıİD]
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
    ORDER BY a.[AdisyonİD] DESC
");

$detayMap = [];
$detayRows = dbQuery("
    SELECT sd.[AdisyonİD], sd.[Adet], u.[ÜrünAdı], sd.[SiparişDurumu], sd.[IptalSebebi]
    FROM [SiparişDetay] sd
    INNER JOIN [Ürünler] u ON sd.[ÜrünİD] = u.[ÜrünİD]
    ORDER BY sd.[SiparişDetayİD] ASC
");
foreach ($detayRows as $d) {
    $etiket = (int)$d['Adet'] . 'x ' . $d['ÜrünAdı'];
    if (($d['SiparişDurumu'] ?? '') === 'İptal') {
        $etiket .= ' [İptal]';
    } elseif (($d['IptalSebebi'] ?? '') === 'İkram') {
        $etiket .= ' [İkram]';
    }
    $detayMap[$d['AdisyonİD']][] = $etiket;
}

$filename = 'restoran_satis_raporu_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
// Türkçe Excel için UTF-8 BOM
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, [
    'Adisyon No',
    'Masa No',
    'Personel',
    'Açılış Zamanı',
    'Kapanış Zamanı',
    'Durum',
    'Ödeme Türü',
    'Ara Toplam (TL)',
    'İndirim (TL)',
    'Net Ciro (TL)',
    'Kapora (TL)',
    'Kasa Tahsilat (TL)',
    'Sipariş Kalemleri'
], ';');

foreach ($rows as $r) {
    $adId = (int)$r['AdisyonİD'];
    $kalemStr = implode(', ', $detayMap[$adId] ?? []);
    fputcsv($out, [
        $adId,
        $r['MasaNo'] ?? '-',
        $r['Personel'],
        $r['AcilisZamani'],
        $r['KapanisZamani'],
        $r['Durum'],
        $r['OdemeTuru'],
        number_format((float)$r['AraToplam'], 2, ',', ''),
        number_format((float)$r['IndirimTutari'], 2, ',', ''),
        number_format((float)$r['NetCiro'], 2, ',', ''),
        number_format((float)$r['Kapora'], 2, ',', ''),
        number_format((float)$r['KasaTahsilat'], 2, ',', ''),
        $kalemStr
    ], ';');
}

fclose($out);
exit;
