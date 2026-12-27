SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
GO

/* ============================================================================
   ADIM 3 - AKILLI ÜRÜN FOTOĞRAFI VE SİSTEM AYARLARI GÖÇ BETİĞİ (T-SQL)
   Tekrar çalıştırılabilir (Idempotent) yapıdadır.
   ============================================================================ */

-- 1. SİSTEM AYARLARI TABLOSU
IF OBJECT_ID('dbo.SistemAyarlari', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[SistemAyarlari] (
        [Anahtar] NVARCHAR(100) NOT NULL CONSTRAINT [PK_SistemAyarlari] PRIMARY KEY,
        [Deger] NVARCHAR(500) NOT NULL CONSTRAINT [DF_SistemAyarlari_Deger] DEFAULT N'',
        [Aciklama] NVARCHAR(250) NULL,
        [GuncellemeZamani] DATETIME NOT NULL CONSTRAINT [DF_SistemAyarlari_Guncelleme] DEFAULT GETDATE()
    );
END
ELSE
BEGIN
    IF COL_LENGTH('dbo.SistemAyarlari', 'Aciklama') IS NULL
        ALTER TABLE [dbo].[SistemAyarlari] ADD [Aciklama] NVARCHAR(250) NULL;
    IF COL_LENGTH('dbo.SistemAyarlari', 'GuncellemeZamani') IS NULL
        ALTER TABLE [dbo].[SistemAyarlari] ADD [GuncellemeZamani] DATETIME NOT NULL CONSTRAINT [DF_SistemAyarlari_Guncelleme2] DEFAULT GETDATE();
END
GO

-- 2. VARSAYILAN İŞLETME PROFİLİ AYARLARI (Yalnızca kayıt yoksa eklenir)
IF NOT EXISTS (SELECT 1 FROM [dbo].[SistemAyarlari] WHERE [Anahtar] = N'RestoranAdi')
    INSERT INTO [dbo].[SistemAyarlari] ([Anahtar], [Deger], [Aciklama]) VALUES (N'RestoranAdi', N'Restoran Sipariş & Yönetim', N'İşletme / Restoran Adı');

IF NOT EXISTS (SELECT 1 FROM [dbo].[SistemAyarlari] WHERE [Anahtar] = N'Slogan')
    INSERT INTO [dbo].[SistemAyarlari] ([Anahtar], [Deger], [Aciklama]) VALUES (N'Slogan', N'Geleneksel lezzetler, hızlı ve modern servis', N'İşletme Sloganı');

IF NOT EXISTS (SELECT 1 FROM [dbo].[SistemAyarlari] WHERE [Anahtar] = N'WifiAdi')
    INSERT INTO [dbo].[SistemAyarlari] ([Anahtar], [Deger], [Aciklama]) VALUES (N'WifiAdi', N'Restoran_Misafir', N'Misafir Wi-Fi Ağ Adı (SSID)');

IF NOT EXISTS (SELECT 1 FROM [dbo].[SistemAyarlari] WHERE [Anahtar] = N'WifiSifresi')
    INSERT INTO [dbo].[SistemAyarlari] ([Anahtar], [Deger], [Aciklama]) VALUES (N'WifiSifresi', N'AfiyetOlsun2026', N'Misafir Wi-Fi Şifresi');

IF NOT EXISTS (SELECT 1 FROM [dbo].[SistemAyarlari] WHERE [Anahtar] = N'AcilisSaati')
    INSERT INTO [dbo].[SistemAyarlari] ([Anahtar], [Deger], [Aciklama]) VALUES (N'AcilisSaati', N'09:00', N'Günlük Açılış Saati');

IF NOT EXISTS (SELECT 1 FROM [dbo].[SistemAyarlari] WHERE [Anahtar] = N'KapanisSaati')
    INSERT INTO [dbo].[SistemAyarlari] ([Anahtar], [Deger], [Aciklama]) VALUES (N'KapanisSaati', N'23:00', N'Günlük Kapanış Saati');

IF NOT EXISTS (SELECT 1 FROM [dbo].[SistemAyarlari] WHERE [Anahtar] = N'VarsayilanKapora')
    INSERT INTO [dbo].[SistemAyarlari] ([Anahtar], [Deger], [Aciklama]) VALUES (N'VarsayilanKapora', N'100', N'Varsayılan Rezervasyon Kapora Tutarı (TL)');
GO

-- 3. ESKİ PLACEHOLDER GÖRSEL YOLLARINI TEMİZLE (Gerçek ürün fotoğraflarına dokunulmaz)
UPDATE [dbo].[Ürünler]
SET [GorselYolu] = NULL
WHERE [GorselYolu] IS NOT NULL
  AND (
      LTRIM(RTRIM([GorselYolu])) = N''
      OR [GorselYolu] LIKE N'%default-food.svg%'
      OR [GorselYolu] LIKE N'%default-drink.svg%'
  );
GO
