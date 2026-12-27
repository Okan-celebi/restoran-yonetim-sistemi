SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
GO

/* ============================================================================
   ADIM 4 - MASA FOTOĞRAFLI VE STOK AYIRTMALI AKILLI REZERVASYON GÖÇ BETİĞİ
   MS SQL Server T-SQL | Tekrar çalıştırılabilir (Idempotent) yapıdadır.
   ============================================================================ */

-- 1. MASALAR TABLOSUNA GÖRSEL VE ÖZELLİK ETİKETİ KOLONLARI
IF COL_LENGTH('dbo.Masalar', 'MasaGorseli') IS NULL
BEGIN
    ALTER TABLE [dbo].[Masalar] ADD [MasaGorseli] NVARCHAR(255) NULL;
END

IF COL_LENGTH('dbo.Masalar', 'OzellikEtiketleri') IS NULL
BEGIN
    ALTER TABLE [dbo].[Masalar] ADD [OzellikEtiketleri] NVARCHAR(255) NULL;
END
GO

-- Mevcut masalara yalnızca etiket alanı boşsa varsayılan özellik etiketlerini ata
UPDATE [dbo].[Masalar] SET [OzellikEtiketleri] = N'Prizli, Sessiz Köşe' WHERE [MasaNo] = 1 AND [OzellikEtiketleri] IS NULL;
UPDATE [dbo].[Masalar] SET [OzellikEtiketleri] = N'Deniz Manzaralı' WHERE [MasaNo] = 2 AND [OzellikEtiketleri] IS NULL;
UPDATE [dbo].[Masalar] SET [OzellikEtiketleri] = N'Deniz Manzaralı, Prizli' WHERE [MasaNo] = 3 AND [OzellikEtiketleri] IS NULL;
UPDATE [dbo].[Masalar] SET [OzellikEtiketleri] = N'Bahçe' WHERE [MasaNo] = 4 AND [OzellikEtiketleri] IS NULL;
UPDATE [dbo].[Masalar] SET [OzellikEtiketleri] = N'Grup Masası, Bahçe', [Kapasite] = CASE WHEN [Kapasite] = 4 THEN 6 ELSE [Kapasite] END WHERE [MasaNo] = 5 AND [OzellikEtiketleri] IS NULL;
GO

-- 2. ADİSYONLAR TABLOSUNA KAPORA VE REZERVASYON BAĞI KOLONLARI
IF COL_LENGTH('dbo.Adisyonlar', 'KaporaTutari') IS NULL
BEGIN
    ALTER TABLE [dbo].[Adisyonlar]
        ADD [KaporaTutari] FLOAT NOT NULL CONSTRAINT [DF_Adisyonlar_KaporaTutari] DEFAULT 0;
END

IF COL_LENGTH('dbo.Adisyonlar', 'RezervasyonİD') IS NULL
BEGIN
    ALTER TABLE [dbo].[Adisyonlar] ADD [RezervasyonİD] INT NULL;
END
GO

-- 3. REZERVASYONLAR TABLOSU
IF OBJECT_ID('dbo.Rezervasyonlar', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[Rezervasyonlar] (
        [RezervasyonİD] INT IDENTITY(1,1) NOT NULL CONSTRAINT [PK_Rezervasyonlar] PRIMARY KEY,
        [RezervasyonKodu] NVARCHAR(20) NOT NULL CONSTRAINT [UQ_Rezervasyonlar_Kod] UNIQUE,
        [MasaİD] INT NOT NULL,
        [AtananMasaİD] INT NULL,
        [AdisyonİD] INT NULL,
        [MusteriAdSoyad] NVARCHAR(120) NOT NULL,
        [Telefon] NVARCHAR(30) NOT NULL,
        [KisiSayisi] INT NOT NULL CONSTRAINT [DF_Rezervasyonlar_Kisi] DEFAULT 2,
        [RezervasyonTarihi] DATE NOT NULL,
        [RezervasyonSaati] NVARCHAR(5) NOT NULL,
        [RezervasyonZamani] DATETIME NOT NULL,
        [SecimModu] NVARCHAR(30) NOT NULL CONSTRAINT [DF_Rezervasyonlar_Mod] DEFAULT N'MasaSecimli',
        [AlternatifKabul] BIT NOT NULL CONSTRAINT [DF_Rezervasyonlar_AltKabul] DEFAULT 0,
        [TelafiIndirimiUygulandi] BIT NOT NULL CONSTRAINT [DF_Rezervasyonlar_Telafi] DEFAULT 0,
        [KaporaTutari] FLOAT NOT NULL CONSTRAINT [DF_Rezervasyonlar_Kapora] DEFAULT 0,
        [KaporaOnay] BIT NOT NULL CONSTRAINT [DF_Rezervasyonlar_KaporaOnay] DEFAULT 1,
        [MusteriNotu] NVARCHAR(250) NULL,
        [Durum] NVARCHAR(30) NOT NULL CONSTRAINT [DF_Rezervasyonlar_Durum] DEFAULT N'Aktif',
        [StokIadeEdildi] BIT NOT NULL CONSTRAINT [DF_Rezervasyonlar_StokIade] DEFAULT 0,
        [OlusturmaZamani] DATETIME NOT NULL CONSTRAINT [DF_Rezervasyonlar_Olusturma] DEFAULT GETDATE(),
        [CheckInZamani] DATETIME NULL,
        [IptalZamani] DATETIME NULL,
        CONSTRAINT [FK_Rezervasyonlar_Masalar] FOREIGN KEY ([MasaİD]) REFERENCES [dbo].[Masalar]([MasaİD])
    );
END
GO

-- 4. REZERVASYON KALEMLERİ TABLOSU (Pişirmeden stok ayırtmalı ön siparişler)
IF OBJECT_ID('dbo.RezervasyonKalemleri', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[RezervasyonKalemleri] (
        [KalemİD] INT IDENTITY(1,1) NOT NULL CONSTRAINT [PK_RezervasyonKalemleri] PRIMARY KEY,
        [RezervasyonİD] INT NOT NULL,
        [ÜrünİD] INT NOT NULL,
        [Adet] INT NOT NULL,
        [BirimFiyat] FLOAT NOT NULL,
        [KalemNotu] NVARCHAR(250) NULL,
        CONSTRAINT [FK_RezKalem_Rezervasyonlar] FOREIGN KEY ([RezervasyonİD]) REFERENCES [dbo].[Rezervasyonlar]([RezervasyonİD]),
        CONSTRAINT [FK_RezKalem_Urunler] FOREIGN KEY ([ÜrünİD]) REFERENCES [dbo].[Ürünler]([ÜrünİD])
    );
END
GO
