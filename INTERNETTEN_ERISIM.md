# Arkadaşınız Farklı Wi‑Fi’den Nasıl Girebilir?

Bilgisayarınızdaki site sadece yerel ağda (localhost / aynı Wi‑Fi) açıktır. **Farklı ağdaki** (farklı Wi‑Fi veya mobil veri) biri için siteyi geçici olarak internete açmanız gerekir. En kolay yol **ngrok** kullanmaktır.

---

## 1. Ngrok nedir?

Ngrok, bilgisayarınızdaki bir portu (örn. 80) geçici bir **internet adresi**ne açar. Arkadaşınız bu adresi tarayıcıda açar; ngrok trafiği sizin XAMPP’inize yönlendirir.

---

## 2. Kurulum (bir kez)

1. **Ücretsiz hesap:** https://ngrok.com/signup adresinden kayıt olun.
2. **İndirme:** https://ngrok.com/download sayfasından Windows için ngrok’u indirip bir klasöre (örn. `C:\ngrok`) çıkartın.
3. **Giriş (auth):** Ngrok sitesinde giriş yaptıktan sonra **Your Authtoken** sayfasındaki token’ı kopyalayın.  
   Komut satırında (ngrok’un olduğu klasörde veya PATH’te):
   ```bash
   ngrok config add-authtoken BURAYA_TOKEN_YAPIŞTIRIN
   ```

---

## 3. XAMPP ve ngrok’u çalıştırma

1. **XAMPP** açık olsun, **Apache** çalışsın (site bilgisayarınızda `http://localhost/cafe-system/public` ile açılıyor olsun).
2. Komut satırında (CMD veya PowerShell) ngrok’u çalıştırın:
   ```bash
   ngrok http 80
   ```
   (XAMPP varsayılan port 80 kullanıyorsa böyle. Farklı port kullanıyorsanız, örn. 8080 ise: `ngrok http 8080` yazın.)

3. Açılan pencerede şöyle bir satır görünür:
   ```text
   Forwarding   https://abc12xyz.ngrok-free.app -> http://localhost:80
   ```
   Buradaki **https://...ngrok-free.app** adresi sizin geçici “internet adresiniz”dir.

---

## 4. Arkadaşınıza göndereceğiniz link

Arkadaşınız tarayıcıda şu adresi açsın (örnek ngrok adresiyle):

```text
https://SIZIN_NGROK_ADRESINIZ.ngrok-free.app/cafe-system/public
```

Örnek:
```text
https://abc12xyz.ngrok-free.app/cafe-system/public
```

- **Menü (deneme için masa seçerek):**  
  `https://SIZIN_NGROK_ADRESINIZ.ngrok-free.app/cafe-system/public`  
  Açınca “Deneme için masa seçin” ile Masa 1’e tıklayıp sipariş deneyebilir.

- **Belirli masa:**  
  `https://SIZIN_NGROK_ADRESINIZ.ngrok-free.app/cafe-system/public?table=1`

---

**Not:** Projedeki `config/config.php` zaten `HTTP_HOST` ile BASE_URL ürettiği için ngrok adresiyle açıldığında linkler ve yönlendirmeler doğru çalışır; ek kod değişikliği gerekmez.

---

## 5. Dikkat edilecekler

- **ngrok’u açık tutun:** ngrok penceresini kapatırsanız link çalışmaz; tekrar `ngrok http 80` (veya kullandığınız port) yazmanız gerekir.
- **Ücretsiz sürümde adres her sefer değişir:** ngrok’u her kapatıp açtığınızda yeni bir adres verir; arkadaşınıza her sefer yeni linki göndermeniz gerekir (veya ücretli planda sabit adres alınır).
- **Sadece deneme için:** Bu yöntem “arkadaşıma göstereyim / test edeyim” için uygundur. Sürekli canlı site için projeyi bir hosting’e (sunucuya) kurmanız gerekir.

---

## Kısa özet

1. ngrok’u kurun ve `ngrok config add-authtoken TOKEN` yapın.
2. XAMPP Apache çalışırken `ngrok http 80` çalıştırın.
3. Çıkan `https://....ngrok-free.app` adresinin sonuna `/cafe-system/public` ekleyip bu linki arkadaşınıza gönderin.
4. Arkadaşınız bu linki kendi telefonunda (farklı Wi‑Fi veya mobil veri) açarak siteyi görür ve deneyebilir.
