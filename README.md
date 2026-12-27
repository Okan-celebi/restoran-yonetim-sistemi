# Restoran & Kafe Sipariş, Rezervasyon ve İşletme Yönetim Otomasyonu

Modern restoran ve kafe işletmeleri için geliştirilmiş; **4 farklı personel rolünü**, **3 dinamik işletme çalışma modunu**, **canlı stok kilidini**, **masa fotoğraflı akıllı rezervasyonu** ve **sabit A4 PDF menü / toplu QR baskı merkezini** tek çatı altında toplayan web tabanlı otomasyon sistemidir.

---

## Öne Çıkan Modüller ve Özellikler

- **4 Rol Bazlı Yetkilendirme & Özel Paneller:**
  - **Yönetici (`yonetici/`):** Satış & ciro analitiği (Chart.js), kategori/ürün/stok/masa/personel yönetimi, işletme modu & profil ayarları, Baskı & Tasarım Merkezi, CSV dışa aktarım ve Z-Raporu.
  - **Garson (`garson/`):** Masa durumu takibi, hızlı masa açma, sepette sipariş oluşturma, sipariş notu/iptal yönetimi ve anlık müşteri masa çağrıları.
  - **Mutfak (`mutfak/`):** Gelen siparişlerin anlık kuyruk takibi, hazırlık durumu güncelleme (`Bekliyor` → `Hazırlanıyor` → `Hazır`) ve mutfak ekranı senkronizasyonu.
  - **Kasa (`kasa/`):** Açık adisyon takibi, kısmi/tam tahsilat, yüzdesel/tutar bazlı indirim, ikram, kapora mahsubu, termal adisyon fişi (`adisyon_yazdir.php`) ve Gün Sonu Özeti (`z_raporu.php`).
- **3 Dinamik İşletme Çalışma Modu (`Garsonlu`, `Kasadan`, `Self-Servis`):**
  - Yönetici panelinden tek tıkla değiştirilebilen çalışma modu sayesinde müşteri QR menüsü (`index.php`) otomatik olarak sadece görüntüleme, kasadan yönlendirme veya doğrudan masadan QR sipariş & garson/hesap çağırma moduna geçer.
- **Canlı Stok Kilidi & Gerçek Zamanlı Senkronizasyon:**
  - MS SQL Server transaction ve satır düzeyinde kilit (`WITH (UPDLOCK, HOLDLOCK)`) kullanarak eşzamanlı siparişlerde ürün stoğunun eksiye düşmesini engeller.
  - `api/live_hub.php` ve `assets/js/live_panel.js` üzerinden paneller arası anlık bildirim zili, masa çağrıları ve ekip duyuru çubuğu (`staff_announcement_bar.php`) sunar.
- **Masa Fotoğraflı ve Stok Ayırtmalı Akıllı Rezervasyon (`rezervasyon.php`):**
  - Masalara özel fotoğraf ve özellik etiketleri (`Prizli`, `Deniz Manzaralı`, `Sessiz Köşe`, `Bahçe`, `Grup Masası`) ile görsel masa seçimi veya otomatik masa atama.
  - Pişirme başlatmadan stok ayırtmalı ön sipariş, kapora takibi, QR kodlu rezervasyon bileti ve check-in yönetimi.
- **Sabit A4 PDF Menü & Toplu QR Baskı Merkezi (`yonetici/baski_merkezi.php`):**
  - Menüdeki ürün sayısına göre otomatik yoğunluk ölçeklemesi yapan, QR kodsuz şık sabit A4 PDF menü üreticisi.
  - 2x2, 2x3 ve 3x3 A4 kesim çizgili toplu masa QR kartı (stand) oluşturucu.

---

## Teknoloji Yığını

- **Backend:** PHP 8.x (PDO `sqlsrv` ve `odbc` çift sürücü destekli, UTF-8 / Windows-1254 tam Türkçe karakter uyumlu `DB` katmanı)
- **Veritabanı:** Microsoft SQL Server (Express / Developer / Standard)
- **Frontend:** HTML5, CSS3, JavaScript (ES6+), Bootstrap 5.3, Bootstrap Icons
- **Grafik & QR Kütüphaneleri:** Chart.js 4.4, QRCode.js 1.0

---

## Kurulum Adımları

1. **Gereksinimler:**
   - Windows üzerinde XAMPP (Apache + PHP 8+) veya IIS + PHP 8+
   - Microsoft SQL Server (örn. `.\SQLEXPRESS`)
   - PHP için `pdo_sqlsrv` veya `pdo_odbc` sürücülerinden en az birinin aktif olması

2. **Dosyaları Yerleştirme:**
   - Projeyi web sunucunuzun kök dizinine (ör. `C:\xampp\htdocs\mesleki_cozumleme`) kopyalayın.

3. **Veritabanını Oluşturma:**
   - SQL Server Management Studio (SSMS) üzerinden `Restoran` adında boş bir veritabanı oluşturun:
     ```sql
     CREATE DATABASE [Restoran];
     ```

4. **Göç (Migration) Betiklerini Sırayla Çalıştırma:**
   - SSMS üzerinde `Restoran` veritabanını seçerek kök dizindeki SQL dosyalarını **sırasıyla** çalıştırın (tüm betikler idempotenttir):
     1. `migration_adim1.sql` — Temel tablo şemaları, kategori/ürün düzenlemeleri, `MasaTalepleri`, `EkipDuyurulari` ve ürün açıklamaları/görselleri
     2. `migration_adim2.sql` — `SiparişDetay` not/iptal kolonları ve `Adisyonlar` indirim/ara toplam alanları
     3. `migration_adim3.sql` — `SistemAyarlari` tablosu ve varsayılan işletme profili
     4. `migration_adim4.sql` — `Rezervasyonlar`, `RezervasyonKalemleri`, masa görseli ve özellik etiketleri

5. **Veritabanı Bağlantısını Doğrulama (`config/db.php`):**
   - `config/db.php` dosyasındaki bağlantı sabitlerini kendi SQL Server örneğinize göre kontrol edin:
     ```php
     define('DB_SERVER', '.\\SQLEXPRESS');
     define('DB_NAME', 'Restoran');
     ```

6. **Başlangıç Verilerini Yükleme (`setup_seed.php`):**
   - Tarayıcıdan `http://localhost/mesleki_cozumleme/setup_seed.php` adresini bir kez çalıştırarak varsayılan 4 personel hesabını, masaları, 9 kategoriyi ve 42 ürünü yükleyin.
   - *(İsteğe bağlı)* İlk kez boş veritabanında `setup_seed.php` çalıştırıldıktan sonra ürün açıklama ve görsellerinin eklenmesi için `migration_adim1.sql` tekrar çalıştırılabilir.

---

## Demo Giriş Bilgileri (`login.php`)

Sisteme `http://localhost/mesleki_cozumleme/login.php` üzerinden aşağıdaki demo hesaplarıyla giriş yapabilirsiniz:

| Rol | Kullanıcı Adı | Görünen Ad Soyad | Şifre | Yönlendirilen Panel |
| :--- | :--- | :--- | :--- | :--- |
| **Yönetici** | `admin` | Sistem Yöneticisi | `1234` | `yonetici/index.php` |
| **Garson** | `garson` | Ahmet Yılmaz | `1234` | `garson/index.php` |
| **Mutfak** | `mutfak` | Mehmet Usta | `1234` | `mutfak/index.php` |
| **Kasa** | `kasa` | Ayşe Demir | `1234` | `kasa/index.php` |

---

## Klasör Yapısı

```text
mesleki_cozumleme/
├── api/                  # Canlı senkronizasyon uç noktaları (live_hub.php)
├── assets/               # CSS, JS (app.js, live_panel.js) ve hazır SVG içecek görselleri
├── config/               # Veritabanı (db.php), yetkilendirme (auth.php) ve sipariş/stok servisi (order_service.php)
├── garson/               # Garson paneli
├── includes/             # Ortak header, footer ve ekip duyuru çubuğu
├── kasa/                 # Kasa tahsilat, termal adisyon yazdırma ve Z-Raporu
├── mutfak/               # Mutfak sipariş hazırlık ekranı
├── uploads/              # Yüklenen masa ve ürün görselleri (.htaccess korumalı)
├── yonetici/             # Yönetici kontrol paneli, CRUD sayfaları ve Baskı & Tasarım Merkezi
├── index.php             # Müşteri dijital QR menüsü
├── login.php             # Personel giriş ekranı
├── rezervasyon.php       # Online akıllı rezervasyon & QR check-in bileti
├── setup_seed.php        # Başlangıç verileri yükleyici
└── migration_adim1..4.sql # MS SQL Server göç betikleri
```
