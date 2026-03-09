# Aktif Sipariş Sistemi – Mimari Özet

## Mantık
- **Masaya özel tek aktif sipariş:** Her masa için aynı anda en fazla bir “açık” sipariş vardır (status: `new`, `preparing`, `ready`). `paid` veya `cancelled` olan siparişler “kapalı” sayılır.
- **QR ile giriş:** Müşteri masanın QR’ını okutunca o masaya bağlanır (session’da `menu_table` + `menu_table_id`).
- **Sepet = Aktif sipariş:** Masa seçiliyse “sepet” aslında o masanın **aktif siparişinin** `order_items` kayıtlarıdır. Ürün ekleyince ya mevcut aktif siparişe kalem eklenir ya da yoksa önce sipariş oluşturulup ona eklenir.
- **Hesap kapatma:** Garson/Admin “ödendi” veya “hesabı kapat” dediğinde sipariş `paid` yapılır, `closed_at` set edilir. Masada artık aktif sipariş kalmaz; yeni QR okutanda yeni sipariş açılır.
- **Geçmiş:** Ödenmiş siparişler `orders` ve `invoices` tablolarında kalır; raporlama ve fatura aynen çalışır.

## Veritabanı
- **restaurant_tables:** Mevcut (id, table_number, token). Masalar buradan.
- **orders:** `table_id` (FK restaurant_tables.id), `status` (new, preparing, ready, paid, cancelled), `total`, `closed_at` eklendi. `table_number` raporlama/ekran için tutuluyor.
- **order_items:** Mevcut yapı aynı.

## Akış
1. **Müşteri QR okutur** → `index.php?token=...` → session’a masa (table_number + table_id) yazılır.
2. **Ürün ekler** → `cart_add.php` → Bu masa için aktif sipariş var mı? Yoksa yeni sipariş oluştur → `order_items`’a ekle.
3. **Checkout** → Aktif siparişin kalemleri gösterilir; düzenleme (adet artır/azalt, sil) aynı sipariş üzerinde yapılır. “Siparişi gönder” = mutfağa gider (zaten DB’de).
4. **Mutfak** → Siparişler new → preparing → ready (teslim edildi) akar.
5. **Fatura** → Sipariş `ready` olunca fatura oluşturulur (bekleyen ödeme).
6. **Garson/Admin “Hesabı kapat”** → Fatura ödendi işaretlenir + sipariş `status=paid`, `closed_at=NOW()`. Masa boşalır.
7. **Aynı masada yeni müşteri** → Aktif sipariş yok → ilk ürün eklenince yeni sipariş açılır.

## Masa durumları (garson/admin)
- **Boş:** Masada `new`/`preparing`/`ready` sipariş yok.
- **Aktif sipariş var:** Masada açık sipariş var (toplam, kalem sayısı gösterilebilir).
- **Hesabı kapat:** Aksiyon; siparişi paid yapınca masa “boş”a döner.

## Dosya Değişiklikleri (sıra ile)
1. **sql/orders_alter_active_order.sql** – Yeni migration (table_id, total, closed_at, status: ready/paid). Önce `sql/restaurant_tables.sql` çalıştırın.
2. **app/services/TableService.php** – `getByTableNumber($tableNumber)` eklendi.
3. **app/services/OrderService.php** – `getActiveOrderByTableId`, `getOrCreateActiveOrderForTable`, `addItemToOrder`, `updateOrderItemQuantity`, `removeOrderItem`, `recalcOrderTotal`, `closeOrder`; `createOrder` table_id/total; status: ready/paid; mutfak için `ready` kullanımı.
4. **app/services/InvoiceService.php** – `createFromOrder` için status `ready` veya `delivered` kabulü; `createMissingForDeliveredOrders` için `ready` dahil.
5. **public/index.php** – Token/table ile `menu_table_id` atanması; sepet aktif siparişten; POST sepete ekleme aktif siparişe.
6. **public/cart_add.php** – Masa seçiliyse aktif siparişe kalem ekleme, JSON count/total.
7. **public/checkout.php** – Masa seçiliyse aktif sipariş kalemleri, item_id ile güncelle/sil; “Siparişi gönder” sadece teşekküre yönlendirir.
8. **public/kitchen.php** – `delivered` → `ready` (durum ve buton).
9. **public/admin.php** – Ödeme alındığında ilgili siparişler `closeOrder` ile kapatılır.
10. **public/payment.php** – Ödeme alındığında masanın aktif siparişi `closeOrder` ile kapatılır.
