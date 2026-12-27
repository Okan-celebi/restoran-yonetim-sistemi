SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
GO

/* ============================================================================
   ADIM 2 - OPERASYONEL İYİLEŞTİRME GÖÇ BETİĞİ (MS SQL SERVER T-SQL)
   Tekrar çalıştırılabilir (Idempotent) yapıdadır.
   ============================================================================ */

-- 1. SİPARİŞDETAY TABLOSUNA SİPARİŞ NOTU, İPTAL SEBEBİ VE OLUŞTURMA ZAMANI
IF COL_LENGTH('dbo.SiparişDetay', 'SiparisNotu') IS NULL
BEGIN
    ALTER TABLE [dbo].[SiparişDetay] ADD [SiparisNotu] NVARCHAR(250) NULL;
END

IF COL_LENGTH('dbo.SiparişDetay', 'IptalSebebi') IS NULL
BEGIN
    ALTER TABLE [dbo].[SiparişDetay] ADD [IptalSebebi] NVARCHAR(100) NULL;
END

IF COL_LENGTH('dbo.SiparişDetay', 'OlusturmaZamani') IS NULL
BEGIN
    ALTER TABLE [dbo].[SiparişDetay] ADD [OlusturmaZamani] DATETIME NULL;
END
GO

IF NOT EXISTS (
    SELECT 1 FROM sys.default_constraints
    WHERE name = N'DF_SiparisDetay_Olusturma'
      AND parent_object_id = OBJECT_ID('dbo.SiparişDetay')
)
BEGIN
    ALTER TABLE [dbo].[SiparişDetay]
        ADD CONSTRAINT [DF_SiparisDetay_Olusturma] DEFAULT GETDATE() FOR [OlusturmaZamani];
END
GO

UPDATE sd
SET sd.[OlusturmaZamani] = COALESCE(a.[BaşlangıçZamanı], GETDATE())
FROM [dbo].[SiparişDetay] sd
LEFT JOIN [dbo].[Adisyonlar] a ON sd.[AdisyonİD] = a.[AdisyonİD]
WHERE sd.[OlusturmaZamani] IS NULL;
GO

-- 2. ADİSYONLAR TABLOSUNA ARA TOPLAM VE İNDİRİM KOLONLARI
IF COL_LENGTH('dbo.Adisyonlar', 'AraToplam') IS NULL
BEGIN
    ALTER TABLE [dbo].[Adisyonlar]
        ADD [AraToplam] FLOAT NOT NULL CONSTRAINT [DF_Adisyonlar_AraToplam] DEFAULT 0;
END

IF COL_LENGTH('dbo.Adisyonlar', 'IndirimTipi') IS NULL
BEGIN
    ALTER TABLE [dbo].[Adisyonlar] ADD [IndirimTipi] NVARCHAR(20) NULL;
END

IF COL_LENGTH('dbo.Adisyonlar', 'IndirimDegeri') IS NULL
BEGIN
    ALTER TABLE [dbo].[Adisyonlar]
        ADD [IndirimDegeri] FLOAT NOT NULL CONSTRAINT [DF_Adisyonlar_IndirimDegeri] DEFAULT 0;
END

IF COL_LENGTH('dbo.Adisyonlar', 'IndirimTutari') IS NULL
BEGIN
    ALTER TABLE [dbo].[Adisyonlar]
        ADD [IndirimTutari] FLOAT NOT NULL CONSTRAINT [DF_Adisyonlar_IndirimTutari] DEFAULT 0;
END
GO

UPDATE [dbo].[Adisyonlar]
SET [AraToplam] = COALESCE([ToplamTutar], 0)
WHERE [AraToplam] = 0 AND COALESCE([ToplamTutar], 0) > 0;
GO
