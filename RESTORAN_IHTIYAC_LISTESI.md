# Restorana Satarken Eklenebilecek İhtiyaçlar

Sistemi restorana satarken müşterinin isteyebileceği veya yasal/ticari olarak gerekebilecek özellikler.

---

## Kritik (Güvenlik & Yasal)

### 1. **Admin / Mutfak girişi (şifre)**
- **Durum:** Şu an admin ve mutfak sayfaları herkese açık.
- **İhtiyaç:** Sadece yetkili personel girebilsin (kullanıcı adı + şifre).
- **Ek:** İsteğe bağlı rol: Admin, Kasa, Mutfak (farklı sayfalara erişim).

### 2. **Fatura / vergi bilgileri**
- **Durum:** `config.php` içinde INVOICE_TAX_OFFICE, INVOICE_TAX_NUMBER var; fatura raporunda kullanılıyor.
- **İhtiyaç:** Restoran vergi mükellefiyse e-fatura / e-arşiv entegrasyonu veya en azından vergi no / vergi dairesi doğru ve yazdırılabilir fatura formatı.
- **Ek:** KDV oranı, fatura seri/no, yasal fatura metni.

### 3. **KVKK / veri saklama**
- **İhtiyaç:** Müşteri verisi (sipariş, masa) saklama süresi, aydınlatma metni, silme talebi. Küçük kafede sadece sipariş/masa varsa basit bir “veri politikası” sayfası ve ayarı yeterli olabilir.

---

## Çok İstenen (Operasyonel)

### 4. **Fiş / makbuz yazdırma**
- **Sipariş fişi:** Sipariş verilir verilmez mutfağa veya kasiyere yazdırma (thermal yazıcı).
- **Ödeme fişi:** Ödeme alındığında müşteriye veya kasa fişi (toplam, ödeme yöntemi, tarih).
- **Teknik:** Tarayıcıdan yazdır (mevcut “Yazdır / PDF kaydet”) veya sunucu tarafında thermal yazıcı API’si.

### 5. **Günlük rapor / kasa raporu**
- **İhtiyaç:** Gün sonu özeti: toplam satış, nakit/kart/online dağılımı, sipariş sayısı, iptal sayısı.
- **Ek:** Tarih aralığına göre rapor (zaten “tarihe göre fatura kes” var; benzer mantıkla satış özeti).

### 6. **İndirim / kampanya**
- **Sabit indirim:** Sepet toplamından X ₺ veya % indirim.
- **Ürün indirimli fiyat:** Seçili ürünlerde kampanya fiyatı (başlangıç–bitiş tarihi).
- **Kupon kodu:** Belirli kodla yüzde veya tutar indirimi.

### 7. **Servis ücreti / kapı ücreti**
- **İhtiyaç:** Sepet toplamına % servis ücreti veya sabit “kapı ücreti” eklenmesi.
- **Ek:** Fatura/fişte “Servis: X ₺” satırı.

### 8. **Masa yönetimi (gelişmiş)**
- **Durum:** Masa numarası QR ile veya manuel; sipariş masaya bağlı.
- **İhtiyaç:** Masa durumu (Boş / Dolu / Rezerve), masa birleştir (hesap birleştir), hesap böl (split bill). Özellikle büyük restoranlar ister.

---

## Pazarlama & Müşteri İlişkisi

### 9. **Rezervasyon**
- **İhtiyaç:** Masa/saat seçimi, iletişim bilgisi, onay/red. Küçük kafe için zorunlu değil; büyük restoran için önemli.

### 10. **Sipariş hazır bildirimi**
- **İhtiyaç:** Sipariş “teslim edildi” veya “hazır” olunca müşteriye SMS veya push bildirim (uygulama varsa). Şu an sadece sayfa üzerinde anlık durum var.

### 11. **Çoklu dil**
- **İhtiyaç:** Menü ve arayüzün Türkçe/İngilizce (veya başka dil) seçeneği. Turistik bölgelerde sık istenir.

---

## Teknik & Yönetim

### 12. **Yedekleme & veri dışa aktarma**
- **İhtiyaç:** Veritabanı yedeği (otomatik veya manuel), satış listesini Excel/CSV indirme.
- **Ek:** “Fatura raporu” benzeri tarih aralıklı satış/fatura listesi export.

### 13. **Çok şube**
- **İhtiyaç:** Birden fazla lokasyon; şube bazlı menü, sipariş ve rapor. Büyük zincirler için gerekir; tek lokasyon için şart değil.

### 14. **Stok / malzeme takibi**
- **İhtiyaç:** Ürün–malzeme ilişkisi, satışa göre stok düşme, kritik stok uyarısı. Daha çok büyük işletme veya franchiselarda istenir.

### 15. **Personel / vardiya**
- **İhtiyaç:** Giriş–çıkış, vardiya bazlı satış raporu, komisyon. İsteğe bağlı; büyük kadrolu restoranlarda talep edilir.

---

## Mevcut Sistemde Olanlar (Satışta Vurgulanabilir)

- QR ile masa bazlı menü ve sipariş
- Anlık sipariş durumu (müşteri ekranında)
- Mutfak paneli (yeni / hazırlanıyor / teslim edildi)
- Ödeme al (masa bazlı, sipariş seçerek tahsilat)
- Faturalar (ödendi / iptal), tarihe göre fatura kes / rapor
- Otomatik sayfa yenileme (mutfak, admin)
- Firma bilgisi ve fatura başlığı (config)
- Kategori / ürün yönetimi, ürün fotoğrafı

---

## Öncelik Özeti (Satış / Geliştirme)

| Öncelik | Özellik              | Not                          |
|--------|-----------------------|------------------------------|
| 1      | Admin/Mutfak şifre    | Güvenlik için neredeyse zorunlu |
| 2      | Fiş yazdırma          | Kasa ve mutfak için sık istenir |
| 3      | Günlük/kasa raporu    | Gün sonu için pratik          |
| 4      | İndirim / kampanya    | Rekabet ve promosyon          |
| 5      | Servis ücreti         | Çok basit ek; restoranlarda yaygın |
| 6      | Vergi / fatura formatı| Vergi mükellefi müşteriler   |
| 7      | Rezervasyon           | Büyük restoran talebi        |
| 8      | Yedekleme / export    | Veri güvenliği ve muhasebe   |

Bu liste, restorana satarken “ek paket” veya “pro” özellikler olarak sunulabilir; müşteri ihtiyacına göre sıra değiştirilebilir.
