SET QUOTED_IDENTIFIER ON;
SET ANSI_NULLS ON;
GO

/* ============================================================================
   ADIM 1 - VERİTABANI GÖÇ VE TEMİZLİK BETİĞİ (MS SQL SERVER T-SQL)
   Tekrar çalıştırılabilir (Idempotent) yapıdadır.
   ============================================================================ */

-- 0. TEMEL TABLO ŞEMALARI GÜVENCESİ (Sıfırdan kurulumlar için)
IF OBJECT_ID('dbo.Kullanıcılar', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[Kullanıcılar] (
        [KullanıcıİD] INT IDENTITY(1,1) NOT NULL CONSTRAINT [PK_Kullanicilar] PRIMARY KEY,
        [KullaniciAdi] NVARCHAR(50) NULL,
        [Ad] NVARCHAR(50) NULL,
        [Soyad] NVARCHAR(50) NULL,
        [Şifre] NVARCHAR(50) NULL,
        [Rol] NVARCHAR(50) NULL
    );
END
ELSE IF COL_LENGTH('dbo.Kullanıcılar', 'KullaniciAdi') IS NULL
BEGIN
    ALTER TABLE [dbo].[Kullanıcılar] ADD [KullaniciAdi] NVARCHAR(50) NULL;
END
GO

IF OBJECT_ID('dbo.Masalar', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[Masalar] (
        [MasaİD] INT NOT NULL CONSTRAINT [PK_Masalar] PRIMARY KEY,
        [MasaNo] INT NULL,
        [Kapasite] INT NULL,
        [Durum] NVARCHAR(50) NULL
    );
END
GO

IF OBJECT_ID('dbo.Kategoriler', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[Kategoriler] (
        [KategoriİD] INT NOT NULL CONSTRAINT [PK_Kategoriler] PRIMARY KEY,
        [KategoriAdi] NVARCHAR(100) NOT NULL,
        [SiraNo] INT NULL
    );
END
GO

IF OBJECT_ID('dbo.Ürünler', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[Ürünler] (
        [ÜrünİD] INT NOT NULL CONSTRAINT [PK_Urunler] PRIMARY KEY,
        [KategoriİD] INT NULL,
        [ÜrünAdı] NVARCHAR(50) NULL,
        [Fiyat] FLOAT NULL,
        [StokMiktarı] INT NULL,
        [AktifMi] BIT NULL
    );
END
GO

IF OBJECT_ID('dbo.Adisyonlar', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[Adisyonlar] (
        [AdisyonİD] INT NOT NULL CONSTRAINT [PK_Adisyonlar] PRIMARY KEY,
        [MasaİD] INT NULL,
        [KullanıcıİD] INT NULL,
        [BaşlangıçZamanı] DATETIME NULL,
        [ToplamTutar] FLOAT NULL,
        [ÖdemeTürü] NVARCHAR(50) NULL,
        [Durum] NVARCHAR(50) NULL
    );
END
GO

IF OBJECT_ID('dbo.SiparişDetay', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[SiparişDetay] (
        [SiparişDetayİD] INT NOT NULL CONSTRAINT [PK_SiparisDetay] PRIMARY KEY,
        [AdisyonİD] INT NULL,
        [ÜrünİD] INT NULL,
        [Adet] INT NULL,
        [BirimFiyat] FLOAT NULL,
        [SiparişDurumu] NVARCHAR(50) NULL
    );
END
GO

-- 1. KATEGORİLER TABLOSU: BOŞLUK TEMİZLİĞİ VE MÜKERRER TEKİLLEŞTİRME
UPDATE [dbo].[Kategoriler]
SET [KategoriAdi] = LTRIM(RTRIM([KategoriAdi]))
WHERE [KategoriAdi] IS NOT NULL;
GO

-- Aynı KategoriAdi değerine sahip mükerrer kategorilere bağlı ürünleri ana (MIN) ID'ye aktar
;WITH DuplicateMap AS (
    SELECT
        [KategoriİD],
        MIN([KategoriİD]) OVER (PARTITION BY [KategoriAdi]) AS [AnaKategoriID]
    FROM [dbo].[Kategoriler]
    WHERE [KategoriAdi] IS NOT NULL
)
UPDATE u
SET u.[KategoriİD] = dm.[AnaKategoriID]
FROM [dbo].[Ürünler] u
INNER JOIN DuplicateMap dm ON u.[KategoriİD] = dm.[KategoriİD]
WHERE dm.[KategoriİD] <> dm.[AnaKategoriID];
GO

-- Mükerrer kategori satırlarını sil
;WITH RankedCats AS (
    SELECT
        [KategoriİD],
        ROW_NUMBER() OVER (PARTITION BY [KategoriAdi] ORDER BY [KategoriİD] ASC) AS [rn]
    FROM [dbo].[Kategoriler]
)
DELETE FROM [dbo].[Kategoriler]
WHERE [KategoriİD] IN (SELECT [KategoriİD] FROM RankedCats WHERE [rn] > 1);
GO

-- KategoriAdi kolonunu NVARCHAR(100) NOT NULL yap ve UNIQUE kısıtlaması ekle
IF EXISTS (
    SELECT 1 FROM sys.columns
    WHERE object_id = OBJECT_ID('dbo.Kategoriler')
      AND name = N'KategoriAdi'
      AND (is_nullable = 1 OR max_length < 200)
)
BEGIN
    ALTER TABLE [dbo].[Kategoriler] ALTER COLUMN [KategoriAdi] NVARCHAR(100) NOT NULL;
END
GO

IF NOT EXISTS (
    SELECT 1 FROM sys.key_constraints
    WHERE name = N'UQ_Kategoriler_KategoriAdi'
      AND parent_object_id = OBJECT_ID('dbo.Kategoriler')
)
BEGIN
    ALTER TABLE [dbo].[Kategoriler]
        ADD CONSTRAINT [UQ_Kategoriler_KategoriAdi] UNIQUE ([KategoriAdi]);
END
GO

-- 2. KATEGORİ YAPISI VE ÜRÜN-KATEGORİ EŞLEŞME ONARIMI
IF EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'İçecekler')
   AND NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Salatalar')
BEGIN
    UPDATE [dbo].[Kategoriler]
    SET [KategoriAdi] = N'Salatalar'
    WHERE [KategoriAdi] = N'İçecekler';
END
GO

IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Çorbalar')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Çorbalar', 1 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Başlangıçlar')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Başlangıçlar', 2 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Salatalar')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Salatalar', 3 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Pideler & Kebaplar')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Pideler & Kebaplar', 4 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Ana Yemekler')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Ana Yemekler', 5 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Makarna & Burger')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Makarna & Burger', 6 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Soğuk İçecekler')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Soğuk İçecekler', 7 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Sıcak İçecekler')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Sıcak İçecekler', 8 FROM [dbo].[Kategoriler];
END
IF NOT EXISTS (SELECT 1 FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Tatlılar')
BEGIN
    INSERT INTO [dbo].[Kategoriler] ([KategoriİD], [KategoriAdi], [SiraNo])
    SELECT COALESCE(MAX([KategoriİD]), 0) + 1, N'Tatlılar', 9 FROM [dbo].[Kategoriler];
END
GO

-- Kategori Sıra Numaralarını Güncelle
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 1 WHERE [KategoriAdi] = N'Çorbalar';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 2 WHERE [KategoriAdi] = N'Başlangıçlar';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 3 WHERE [KategoriAdi] = N'Salatalar';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 4 WHERE [KategoriAdi] = N'Pideler & Kebaplar';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 5 WHERE [KategoriAdi] = N'Ana Yemekler';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 6 WHERE [KategoriAdi] = N'Makarna & Burger';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 7 WHERE [KategoriAdi] = N'Soğuk İçecekler';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 8 WHERE [KategoriAdi] = N'Sıcak İçecekler';
UPDATE [dbo].[Kategoriler] SET [SiraNo] = 9 WHERE [KategoriAdi] = N'Tatlılar';
GO

-- Mevcut 42 Ürünü Doğru Kategorilerine Ata
UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Çorbalar')
WHERE [ÜrünİD] IN (1, 2, 13, 14);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Başlangıçlar')
WHERE [ÜrünİD] IN (15, 16, 17);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Salatalar')
WHERE [ÜrünİD] IN (18, 19, 20);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Pideler & Kebaplar')
WHERE [ÜrünİD] IN (3, 4, 5, 21, 22, 23, 24);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Ana Yemekler')
WHERE [ÜrünİD] IN (6, 25, 26, 27);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Makarna & Burger')
WHERE [ÜrünİD] IN (28, 29, 30, 31);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Soğuk İçecekler')
WHERE [ÜrünİD] IN (7, 8, 9, 32, 33, 34);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Sıcak İçecekler')
WHERE [ÜrünİD] IN (10, 35, 36, 37, 38, 39);

UPDATE [dbo].[Ürünler] SET [KategoriİD] = (SELECT [KategoriİD] FROM [dbo].[Kategoriler] WHERE [KategoriAdi] = N'Tatlılar')
WHERE [ÜrünİD] IN (11, 12, 40, 41, 42);
GO

-- 3. ÜRÜNLER VE ADİSYONLAR TABLOLARINA YENİ KOLONLAR
IF COL_LENGTH('dbo.Ürünler', 'Aciklama') IS NULL
BEGIN
    ALTER TABLE [dbo].[Ürünler] ADD [Aciklama] NVARCHAR(300) NULL;
END

IF COL_LENGTH('dbo.Ürünler', 'GorselYolu') IS NULL
BEGIN
    ALTER TABLE [dbo].[Ürünler] ADD [GorselYolu] NVARCHAR(500) NULL;
END

IF COL_LENGTH('dbo.Adisyonlar', 'KapanışZamanı') IS NULL
BEGIN
    ALTER TABLE [dbo].[Adisyonlar] ADD [KapanışZamanı] DATETIME NULL;
END
GO

UPDATE [dbo].[Adisyonlar]
SET [KapanışZamanı] = [BaşlangıçZamanı]
WHERE [Durum] = N'Kapandı' AND [KapanışZamanı] IS NULL;
GO

-- 4. MASATALEPLERİ VE EKİPDUYURULARI TABLOLARI
IF OBJECT_ID('dbo.MasaTalepleri', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[MasaTalepleri] (
        [TalepİD] INT IDENTITY(1,1) NOT NULL CONSTRAINT [PK_MasaTalepleri] PRIMARY KEY,
        [MasaİD] INT NOT NULL,
        [MasaNo] INT NOT NULL,
        [TalepTuru] NVARCHAR(50) NOT NULL,
        [NotMetni] NVARCHAR(200) NULL,
        [Durum] NVARCHAR(30) NOT NULL CONSTRAINT [DF_MasaTalepleri_Durum] DEFAULT N'Bekliyor',
        [OlusturmaZamani] DATETIME NOT NULL CONSTRAINT [DF_MasaTalepleri_Olusturma] DEFAULT GETDATE(),
        [KapanmaZamani] DATETIME NULL,
        [KapatanKullaniciID] INT NULL,
        CONSTRAINT [FK_MasaTalepleri_Masalar] FOREIGN KEY ([MasaİD]) REFERENCES [dbo].[Masalar]([MasaİD])
    );
END
ELSE
BEGIN
    IF COL_LENGTH('dbo.MasaTalepleri', 'MasaNo') IS NULL
        ALTER TABLE [dbo].[MasaTalepleri] ADD [MasaNo] INT NOT NULL DEFAULT 1;
    IF COL_LENGTH('dbo.MasaTalepleri', 'TalepTuru') IS NULL
        ALTER TABLE [dbo].[MasaTalepleri] ADD [TalepTuru] NVARCHAR(50) NOT NULL DEFAULT N'Garson Çağır';
    IF COL_LENGTH('dbo.MasaTalepleri', 'NotMetni') IS NULL
        ALTER TABLE [dbo].[MasaTalepleri] ADD [NotMetni] NVARCHAR(200) NULL;
    IF COL_LENGTH('dbo.MasaTalepleri', 'Durum') IS NULL
        ALTER TABLE [dbo].[MasaTalepleri] ADD [Durum] NVARCHAR(30) NOT NULL DEFAULT N'Bekliyor';
    IF COL_LENGTH('dbo.MasaTalepleri', 'OlusturmaZamani') IS NULL
        ALTER TABLE [dbo].[MasaTalepleri] ADD [OlusturmaZamani] DATETIME NOT NULL DEFAULT GETDATE();
    IF COL_LENGTH('dbo.MasaTalepleri', 'KapanmaZamani') IS NULL
        ALTER TABLE [dbo].[MasaTalepleri] ADD [KapanmaZamani] DATETIME NULL;
    IF COL_LENGTH('dbo.MasaTalepleri', 'KapatanKullaniciID') IS NULL
        ALTER TABLE [dbo].[MasaTalepleri] ADD [KapatanKullaniciID] INT NULL;
END
GO

IF OBJECT_ID('dbo.EkipDuyurulari', 'U') IS NULL
BEGIN
    CREATE TABLE [dbo].[EkipDuyurulari] (
        [DuyuruİD] INT IDENTITY(1,1) NOT NULL CONSTRAINT [PK_EkipDuyurulari] PRIMARY KEY,
        [Mesaj] NVARCHAR(250) NOT NULL,
        [GonderenAd] NVARCHAR(100) NOT NULL,
        [GonderenRol] NVARCHAR(50) NOT NULL,
        [AktifMi] BIT NOT NULL CONSTRAINT [DF_EkipDuyurulari_Aktif] DEFAULT 1,
        [OlusturmaZamani] DATETIME NOT NULL CONSTRAINT [DF_EkipDuyurulari_Zaman] DEFAULT GETDATE()
    );
END
GO

-- 5. 42 ÜRÜN İÇİN ÖZEL TÜRKÇE AÇIKLAMA VE GÖRSEL ATAMALARI
-- Çorbalar
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Tereyağlı kırmızı biber sosu ve kıtır ekmek eşliğinde geleneksel süzme kırmızı mercimek çorbası.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1547592166-23ac45744acd?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 1;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Nane, pul biber ve bulgurun uyumuyla ağır ateşte pişirilmiş yöresel ezogelin çorbası.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1603105037880-880cd4edfb0d?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 2;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Közlenmiş tarla domatesleri ve taze rendelenmiş kaşar peyniriyle servis edilen kadifemsi çorba.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1578020190125-f4f7c18bc9cb?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 13;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Süzme yoğurt, pirinç ve kızgın tereyağında yakılmış kuru nane ile ferahlatıcı klasik lezzet.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1613844237701-8f3664fc2eff?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 14;

-- Başlangıçlar
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Ezine beyaz peyniri ve ince kıyım maydanoz dolgulu, altın sarısı çıtır yufka sarmaları.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1601050690597-df0568f70950?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 15;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Sızma zeytinyağı, kimyon ve tahinle harmanlanmış ipeksi nohut ezmesi, sıcak pide eşliğinde.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1577805947697-89e18249d767?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 16;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Meşe közünde pişmiş kemer patlıcan, sarımsak, süzme yoğurt ve sızma zeytinyağı dokunuşu.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1541518763669-27fef04b14ea?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 17;

-- Salatalar
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Küp doğranmış sulu domates, çıtır salatalık, yeşil biber, taze maydanoz ve nar ekşili sos.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1540420773420-3366772f4999?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 18;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Izgara tavuk dilimleri, parmesan yaprakları, sarımsaklı kruton ve özel Sezar soslu göbek marul.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1550304943-4f24f54ddde9?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 19;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Taze Akdeniz yeşillikleri, mor lahana, havuç rendesi ve limon-zeytinyağı soslu hafif salata.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1512621776951-a57141f2eefd?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 20;

-- Pideler & Kebaplar
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Özel baharatlarla dinlendirilmiş dana kasap köfte; közlenmiş biber, domates ve tereyağlı pilav ile.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1529042410759-befb1204b468?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 3;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Yoğurt ve kekik marinasyonlu yumuşacık tavuk göğsü şiş, köz sebzeler ve sıcak lavaş eşliğinde.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1555939594-58d7cb561ad1?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 4;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Tırnak pide üzerinde yaprak döner, özel domates sosu, kızgın köy tereyağı ve tava yoğurdu.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1561651823-34feb02250e4?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 5;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Zırhta çekilmiş kuzu ve dana kıymasıyla meşe kömüründe pişirilen acılı kebap, sumaklı soğan ile.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1603360946369-dc9bb6258143?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 21;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Taş fırında kızarmış ince hamur üzerinde dana bonfile kuşbaşı, domates ve yeşil biber.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 22;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Odun ateşinde çıtırlaşan el açması hamur ve bol erimiş taze Trakya kaşar peyniri.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1574071318508-1cdbab80d002?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 23;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Taş fırından sıcak çıkan çıtır ikili lahmacun; bol maydanoz, taze nane ve limon dilimleriyle.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1565299624946-b28f40a0ae38?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 24;

-- Ana Yemekler
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Güveçte ağır ateşte kemik suyuyla pişirilmiş tereyağlı geleneksel İspir kuru fasulyesi.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 6;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Köz patlıcanlı kaşarlı beğendi yatağında lokum gibi pişirilmiş soslu dana tas kebabı.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1544025162-d76694265947?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 25;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'El açması kıyma dolgulu Kayseri mantısı; sarımsaklı yoğurt, sumak ve kızgın tereyağı sosuyla.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1496116218417-1a781b1c416c?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 26;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Taze biberiye ve sarımsakla fırınlanmış nar gibi kızarmış tavuk, baharatlı fırın patates ile.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1598103442097-8b74394b95c6?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 27;

-- Makarna & Burger
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Ağır ateşte pişmiş dana kıymalı ve taze fesleğenli İtalyan domates soslu spagetti.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1621996346565-e3dbc646d9a9?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 28;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Sote kültür mantarı, ızgara tavuk şeritleri ve parmesan peynirli krema soslu fettuccine.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1645112411341-6c4fd023714a?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 29;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Brioche ekmeğinde 150 gr ızgara dana burger köftesi, karamelize soğan, turşu ve patates kızartması.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1568901346375-23c9450c58cd?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 30;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Çift kat erimiş cheddar peynirli sulu dana burger köftesi, özel burger sosu ve çıtır patates ile.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1550547660-d9450f859349?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 31;

-- Soğuk İçecekler
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Doğal yayık yoğurdundan günlük çırpılmış bol köpüklü soğuk ayran.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1550583724-b2692b85b150?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 7;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Buz ve limon dilimi eşliğinde soğuk servis edilen gazlı içecek (330 ml).',
    [GorselYolu] = N'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 8;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Soğuk veya oda sıcaklığında servis edilen doğal kaynak suyu (500 ml).',
    [GorselYolu] = N'https://images.unsplash.com/photo-1548839140-29a749e1cf4d?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 9;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Taze sıkılmış limon suyu ve nane yapraklarıyla hazırlanan ev yapımı serinletici limonata.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1621263764928-df1444c5e859?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 32;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Sipariş anında mevsim portakallarından taze sıkılmış katkısız C vitamini deposu.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1600271886742-f049cd451bba?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 33;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Doğal mineralli maden suyu ve ferahlatıcı meyve aromasıyla buzlu soğuk servis.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 34;

-- Sıcak İçecekler
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Karadeniz yapraklarından taze demlenmiş, ince belli bardakta tavşan kanı sıcak çay.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1576092768241-dec231879fc3?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 10;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Bakır cezvede ağır ağır pişirilmiş bol köpüklü Türk kahvesi, çifte kavrulmuş lokum eşliğinde.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1514432324607-a09d9b4aefdd?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 35;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Taze çekilmiş espresso ve kadifemsi buharda ısıtılmış sütün yumuşak içimli buluşması.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1570968915860-54d5c301fa9f?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 36;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Yoğun İtalyan espressosu üzerinde dengeli sıcak süt ve yoğun süt köpüğü katmanı.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1572442388796-11668a67e53d?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 37;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Belçika kuvertür çikolatası ve tam yağlı sütle hazırlanan yoğun kıvamlı sıcak içecek.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1542990253-0d0f5be5f0ed?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 38;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Ihlamur, papatya veya kuşburnu seçenekleriyle fincanda demlenen doğal bitki çayı.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1597481499750-3e6b22637e12?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 39;

-- Tatlılar
UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Toprak güveçte üstü nar gibi kızartılmış, kavrulmuş Giresun fındığı serpili köy sütlacı.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1488477181946-6428a0291777?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 11;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Özel Hatay peyniriyle sıcak şerbetlenen çıtır tel kadayıf, bol Antep fıstığı ile.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1579372786545-d24232daf58c?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 12;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Üç farklı sütle ıslatılmış hafif pandispanya üzerinde ev yapımı karamel soslu tatlı.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1621303837174-89787a7d4729?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 40;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Tereyağlı bisküvi tabanı üzerinde fırınlanmış kremamsı peynir dolgusu ve orman meyveli sos.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1533134242443-d4fd215305ad?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 41;

UPDATE [dbo].[Ürünler] SET
    [Aciklama] = N'Pastacı kreması dolgulu taze şu topları üzerinde yoğun sıcak bitter çikolata sosu.',
    [GorselYolu] = N'https://images.unsplash.com/photo-1606313564200-e75d5e30476c?auto=format&fit=crop&w=600&q=80'
WHERE [ÜrünİD] = 42;
GO
