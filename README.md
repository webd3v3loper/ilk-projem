# QR Menü Projesi

Müşterilerin masadaki QR kodu okutarak açtığı, mobil uyumlu dijital menü ve menüyü yönetmek için admin paneli.

## Özellikler

- **Müşteri menüsü**: QR ile açılan tek sayfa, kategorilere göre ürün listesi, hızlı gezinme linkleri
- **Admin paneli**: Kategori ve ürün ekleme/düzenleme/silme, eklenen resimler sekmesi
- **QR menü (masa bazlı)**: Her masa için ayrı QR (`index.php?table=1`, `?table=2` …). Müşteri sepete ekleyip siparişi tamamlar; sipariş mutfağa “Yeni” olarak düşer.
- **Mutfak paneli**: Başlık “Siparişler”, altında masa numarası ve anlık siparişler. Admin/Menü linki yok. Yeni siparişte Onayla (yeşil) / İptal et (kırmızı, onaylı); İptal sipariş geçmişine eklenir. Sipariş geçmişi bölümü: iptal ve teslim edilenler.
- **Admin**: Siparişler / Fatura sekmesi — tüm siparişler listelenir (fatura için temel).
- **Mobil uyumlu**: Menü telefonda rahat okunabilir

## Gereksinimler

- XAMPP (Apache + PHP 7.4+ + MySQL)
- PHP PDO MySQL extension (XAMPP’te varsayılan gelir)

## Kurulum

1. **Projeyi XAMPP içine koyun**  
   Örnek: `C:\xampp\htdocs\cafe-system`

2. **Veritabanını oluşturun**
   - phpMyAdmin’i açın: `http://localhost/phpmyadmin`
   - “İçe Aktar” (Import) ile `sql/schema.sql` dosyasını seçip çalıştırın  
   **veya**  
   - MySQL komut satırı:  
     `mysql -u root -p qr_menu < sql/schema.sql`  
   - Sipariş tabloları schema içindedir. Eski kurulumda sadece sipariş için:  
     `mysql -u root -p qr_menu < sql/orders.sql`

3. **Yapılandırma (isteğe bağlı)**  
   `config/config.php` içinde veritabanı bilgileri ve `BASE_URL` değerini kendi ortamınıza göre düzenleyin.  
   Örnek canlı site:  
   `define('BASE_URL', 'https://siteniz.com/menu');`

## Kullanım

- **Menü (müşteri)**:  
  `http://localhost/cafe-system/public/index.php?table=1` (masa 1), `?table=2` (masa 2) …  
  Her masa için ayrı QR oluşturun; müşteri menüden sepete ekleyip “Siparişi tamamla” ile gönderir.

- **Admin**:  
  `http://localhost/cafe-system/public/admin.php`  
  Kategoriler, ürünler ve eklenen resimler.

- **Mutfak paneli**:  
  `http://localhost/cafe-system/public/kitchen.php`  
  Sadece “Siparişler” başlığı, masa numarası ve anlık siparişler. Yeni → Onayla / İptal et (iptal sipariş geçmişine eklenir). Altında “Sipariş geçmişi” bölümü.

## Klasör yapısı

```
cafe-system/
├── app/
│   ├── core/
│   │   └── Database.php
│   ├── services/
│   │   └── MenuService.php
│   └── bootstrap.php
├── config/
│   └── config.php
├── public/
│   ├── index.php   ← QR menü sayfası
│   └── admin.php   ← Admin paneli
├── sql/
│   └── schema.sql
└── README.md
```

## Notlar

- Admin sayfası şu an şifresizdir. Canlıya alırken mutlaka HTTP auth veya kendi giriş sisteminizle koruyun.
- `BASE_URL` değeri QR’da kullanılacak tam adres olmalı (müşteri bu adrese gidecek).
