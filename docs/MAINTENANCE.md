# Bảo trì & tự chuyển hướng khi lỗi

Mục tiêu: khi hub `maihuyhoat.io.vn` gặp sự cố **hoặc** bạn chủ động bảo trì,
người dùng được đưa về **https://baotri.maihuyhoat.io.vn** thay vì thấy trang
lỗi trắng.

```
                    ┌─────────────────────────────────────────┐
   Người dùng ─────▶│  maihuyhoat.io.vn (hub PHP trên PC)     │
                    └───────────────┬─────────────────────────┘
                                    │
        TẦNG 1 (app, index.php)     │  lỗi exception / bảo trì chủ động
        ────────────────────────────┼──────────────────────────────▶ 302
                                    │                                baotri...
        TẦNG 3 (Cloudflare)         │  PHP/Apache CHẾT (502/522/524)
        ────────────────────────────┴──────────────────────────────▶ Custom
                                                                     Error Page
```

---

## 3 tầng — vì sao cần cả 3

| Tầng | Xử lý được | KHÔNG xử lý được |
|---|---|---|
| **1. App** (`helpers/Maintenance.php`) | exception PHP, DB rớt, bảo trì chủ động | PHP fatal, Apache chết, 502 |
| **2. Script** (`bin/maintenance.sh`) | bật/tắt bảo trì trong 1 giây | — |
| **3. Cloudflare** (Custom Error Page) | **502/522/524** khi origin chết hẳn | 200/302 (app còn sống) |

Tầng 3 là **cách duy nhất** hoạt động khi PHP không chạy để redirect.

---

## Hành vi đã chốt

| Request | Khi bảo trì | Khi lỗi runtime |
|---|---|---|
| `/`, `/blog`, `/ky-thi/*`… | **302** → baotri | **302** → baotri |
| `/api/*` (24 route JSON) | **503 JSON** `{ok:false,error:"…"}` | **503 JSON** |
| `/admin`, `/admin/*` | **cho qua** (để sửa lỗi) | cho qua |
| `/login` | cho qua | cho qua |
| `/assets/*`, `/storage/cv/*` | cho qua | cho qua |
| `/baotri` | cho qua | cho qua |
| **404** (link gõ sai) | **giữ trang 404** | — |

### Vì sao không redirect 404

Redirect 404 về baotri sẽ:
- làm Google đánh dấu **cả site** lỗi (mất SEO),
- khiến học sinh tưởng toàn bộ nội dung bị xoá khi chỉ gõ sai 1 ký tự.

404 đã có trang riêng đẹp tại `view/404.php`.

### Vì sao `/api/*` không redirect

24 route `/api/*` trả JSON. Redirect sẽ trả HTML → `fetch().json()` ném lỗi,
frontend vỡ mà không hiện được thông báo. Trả `503 JSON` để widget AI hiện
đúng câu "hệ thống bảo trì".

---

## Tầng 1 — bật bảo trì từ app

Bật bằng **một trong hai cách**:

```bash
# Cách A (khuyến nghị): script, không sửa .env, không restart
sudo -u www-data bin/maintenance.sh on        # vô thời hạn
sudo -u www-data bin/maintenance.sh on 2h     # tự tắt sau 2 giờ
sudo -u www-data bin/maintenance.sh status
sudo -u www-data bin/maintenance.sh off
```

```env
# Cách B: .env (cần restart)
MAINTENANCE_MODE=1
```

Script tạo `storage/maintenance.flag`; `index.php` đọc ở mọi request (1 `stat()`,
rất rẻ). Cờ có hạn tự hết hạn và tự xoá.

### Admin vẫn vào được

Bảo trì **không** chặn `/admin` và `/login` — bạn cần vào để sửa lỗi.
Ngoài ra có 3 cách bypass khi cần xem site thật:

| Cách | Cấu hình |
|---|---|
| Đăng nhập giáo viên | tự động (không cần cấu hình) |
| IP allowlist | `MAINTENANCE_ALLOW_IPS=203.0.113.7,10.0.0.0/8` |
| Cookie bí mật | `MAINTENANCE_BYPASS_SECRET=<32+ ký tự>` rồi `bin/maintenance.sh bypass-url` |

---

## Tầng 2 — env đầy đủ

```env
# ---------- Bảo trì ----------
# Bật khi =1 (thay cho cờ tệp nếu muốn cố định qua .env)
MAINTENANCE_MODE=0

# Trang đích. Đổi nếu dùng hostname khác.
MAINTENANCE_URL=https://baotri.maihuyhoat.io.vn

# Đường dẫn cờ (mặc định storage/maintenance.flag)
MAINTENANCE_FLAG=

# IP được bỏ qua bảo trì (dấu phẩy; hỗ trợ CIDR)
MAINTENANCE_ALLOW_IPS=

# Cho phép vào bằng cookie (tạo bằng openssl rand -hex 32)
MAINTENANCE_BYPASS_SECRET=

# 0 = không chuyển hướng khi lỗi runtime (giữ trang 500)
MAINTENANCE_REDIRECT_ON_ERROR=1
```

---

## Tầng 3 — PC tắt hẳn (origin chết)

**Đây là câu hỏi quan trọng nhất:** khi PC tắt, không có PHP nào chạy nên
`helpers/Maintenance.php` **không thể** redirect. Phải xử lý ở Cloudflare.

### Custom Errors không dùng được trên gói Free

Theo tài liệu Cloudflare, **Custom Errors yêu cầu gói Pro trở lên**
(Free: `Availability: No`, `Number of rules: 0`). Nếu bạn đang ở Free thì
phương án đó không khả thi.

### Giải pháp: Cloudflare Worker (miễn phí, 100k req/ngày)

Worker chạy ở edge, **độc lập hoàn toàn với PC**. Đã viết sẵn:

- Mã: [`phone-site/cloudflare/worker.js`](../phone-site/cloudflare/worker.js)
- Cấu hình: [`phone-site/cloudflare/wrangler.toml`](../phone-site/cloudflare/wrangler.toml)
- Hướng dẫn đầy đủ: [`phone-site/docs/CLOUDFLARE-FALLBACK.md`](../phone-site/docs/CLOUDFLARE-FALLBACK.md)
- Test: `node tests/worker-fallback.test.js` (**19/19 pass**)

Hành vi:

| Request | Origin lỗi | Kết quả |
|---|---|---|
| `GET /`, `/blog`, `/ky-thi/*` | 502/521/522/530/timeout | **200** + trang bảo trì **tại URL cũ** |
| `GET /api/*` | lỗi | **503 JSON** |
| `GET /assets/*` | lỗi | **503** text ngắn |
| `POST` (nộp bài…) | lỗi | **503 JSON** (không trả 200 giả) |
| Bất kỳ | origin **200/301/302/404** | **nguyên văn** — không can thiệp |

Cài 1 lần:

```bash
npm i -D wrangler && npx wrangler login
cd phone-site/cloudflare && npx wrangler deploy
# Dashboard → Workers & Pages → hub-maintenance-fallback → Settings → Triggers
#   Add route:  maihuyhoat.io.vn/*  và  www.maihuyhoat.io.vn/*
```

> Không thêm route cho `baotri.` / `admin.` — hai host đó ở tunnel riêng.

### Nếu bạn có gói Pro: Custom Error Page cũng được

Pro+ có thể dùng **Rules → Settings → Custom Errors** thay Worker:

| Trường | Giá trị |
|---|---|
| Error code | `502`, `522`, `524` |
| URL | `https://baotri.maihuyhoat.io.vn` |
| Status | `302 Found` |

Worker vẫn tốt hơn ở điểm **giữ URL cũ** và **không đổi 404**.

## Tầng 3b — Cloudflare Custom Error Page (dự phòng, cần Pro)

Chỉ làm được trên dashboard Cloudflare (script không làm hộ). Một lần duy nhất:

1. Vào **Cloudflare Dashboard → chọn zone `maihuyhoat.io.vn`**.
2. **Rules → Settings → Custom Errors** (một số giao diện: *Error Pages*).
3. **Create Custom Error Page**:

| Trường | Giá trị |
|---|---|
| Error code | `502`, `522`, `524` (làm 3 lần, hoặc chọn "All 5xx") |
| URL | `https://baotri.maihuyhoat.io.vn` |
| Status | `302 Found` |

4. **Save**.

Kết quả: khi Apache/PHP trên PC chết → Cloudflare trả 502 → trình duyệt nhảy
sang trang bảo trì.

> Nếu dùng **Cloudflare Access** cho `admin...`, đừng gắn Access cho
> `baotri...` (người dùng cuối cần xem được trang bảo trì).

### Kiểm tra tầng 3

```bash
# Trên PC: tắt hub rồi gọi từ ngoài
docker compose stop app          # hoặc sudo systemctl stop apache2
curl -sS -o /dev/null -w '%{http_code} %{redirect_url}\n' https://maihuyhoat.io.vn/
# mong: 302 https://baotri.maihuyhoat.io.vn
docker compose start app
```

---

## Kiểm chứng đã chạy

```bash
# 1. Unit test logic (49 test, không cần DB)
php tests/maintenance.test.php

# 2. Thử thật bằng PHP built-in server (không cần Apache)
MAINTENANCE_MODE=1 php -S 127.0.0.1:18181 -t . router-test.php

# 3. Bật/tắt thật
sudo -u www-data bin/maintenance.sh on
curl -sSI http://localhost:81/ | head -3        # 302 + Location
sudo -u www-data bin/maintenance.sh off
```

Kết quả thực đo với `MAINTENANCE_MODE=1`:

```
/                    -> 302 https://baotri.maihuyhoat.io.vn/
/blog                -> 302 https://baotri.maihuyhoat.io.vn/
/ky-thi/1            -> 302 https://baotri.maihuyhoat.io.vn/
/admin               -> 302 /login           (được miễn, tự về login)
/login               -> 200                  (được miễn)
/assets/css/hub.css  -> 200                  (được miễn)
/api/ai/widget/config-> 503 JSON             (không redirect)
```

---

## Chống vòng lặp

Nếu baotri **cũng** lỗi, redirect vô hạn sẽ nhốt người dùng. Ba lớp chặn:

1. **Đếm hop trong phiên** — quá 2 lần → trả trang 503 tĩnh có link, không 302.
2. **Host trùng** — nếu `MAINTENANCE_URL` cùng host với site đang chạy → 503.
3. **Referer từ baotri** — request đến từ trang bảo trì → 503.

Trang 503 tĩnh vẫn có nút "Trang thông tin bảo trì" để người dùng tự bấm.

---

## Lỗi phổ biến

| Triệu chứng | Nguyên nhân | Xử lý |
|---|---|---|
| Bật bảo trì mà `/` vẫn 200 | `storage/` không cho Apache ghi | `sudo chown www-data storage` hoặc dùng `MAINTENANCE_MODE=1` |
| Vào `/admin` bị đá sang baotri | sai phiên | đăng nhập lại `/login` (được miễn) |
| API trả HTML | có proxy/CDN tự redirect 5xx | kiểm tra Custom Error Page không gắn cho `/api/*` |
| Người dùng kẹt vòng lặp | baotri cũng lỗi | tự trả 503 sau 2 hop; kiểm tra baotri |
| Fatal error (trắng trang) vẫn không redirect | PHP fatal không qua `catch` | tầng 3 Cloudflare; hoặc `display_errors=0` + xem `error_log` |
