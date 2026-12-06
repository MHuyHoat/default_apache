# Khi PC tắt: tự trỏ về trang bảo trì bằng Cloudflare Worker

## Vấn đề

```
PC tắt hẳn → cloudflared trên PC không chạy → origin chết
           → Cloudflare trả 502/521/522/530
           → KHÔNG có PHP nào chạy để redirect
```

Tầng app (`helpers/Maintenance.php`) vô dụng trong trường hợp này **vì không có
code nào chạy**. Cần giải pháp ở tầng Cloudflare.

## Sự thật về các lựa chọn trên Cloudflare

| Cách | Gói | Phù hợp? |
|---|---|---|
| **Custom Errors (Error Page)** | **Pro trở lên** — Free **không có** | ❌ cần trả phí |
| **Always Online** | Free được dùng | ❌ chỉ trả **bản cache** của chính page cũ; trang bảo trì mới không có trong cache; HTML động thường không cache |
| **Redirect Rule** | Free có | ❌ chạy **trước** khi gọi origin, không "khi origin lỗi" |
| **Load Balancer fallback pool** | Enterprise | ❌ |
| **Cloudflare Worker** | **Free 100k req/ngày** | ✅ **chọn cái này** |

Worker nằm ở edge, **độc lập hoàn toàn với PC**. PC tắt thì Worker vẫn chạy.

---

## Kiến trúc

```
                        ┌──────────────────────────────────┐
   Người dùng ─────────▶│ Cloudflare Edge → Worker          │
                        │  1. gọi origin (maihuyhoat.io.vn)│
                        │  2. origin OK  → trả nguyên văn   │
                        │  3. origin LỖI/không tới được     │
                        │     → trả trang bảo trì ngay tại  │
                        │       URL cũ (200, giữ địa chỉ)   │
                        └──────────────────────────────────┘
```

**Giữ URL cũ** (không đổi thanh địa chỉ) tốt hơn redirect sang
`baotri...` trong trường hợp này:
- Học sinh đang ở `/ky-thi/5` thấy ngay thông báo, không mất ngữ cảnh.
- Google không thấy redirect 302 hàng loạt (giữ SEO).
- Không phụ thuộc `baotri...` còn sống hay không.

Muốn đổi hẳn sang `baotri...` (302) cũng được — chỉ sửa 1 dòng trong Worker
(đã ghi chú trong mã).

---

## Cài đặt (5 phút, làm 1 lần)

### 1. Cài wrangler

```bash
npm i -D wrangler        # hoặc: npm i -g wrangler
npx wrangler login
```

### 2. Tạo Worker

```bash
mkdir -p phone-site/cloudflare && cd phone-site/cloudflare
```

Tệp `wrangler.toml`:

```toml
name = "hub-maintenance-fallback"
main = "worker.js"
compatibility_date = "2026-01-01"

# KHÔNG dùng workers.dev — chạy trên chính hostname của bạn.
# Route khai báo ở bước 3.
```

### 3. Trỏ route về Worker

Dashboard → **Workers & Pages → hub-maintenance-fallback → Settings → Triggers
→ Add route**:

```
maihuyhoat.io.vn/*          → hub-maintenance-fallback
www.maihuyhoat.io.vn/*      → hub-maintenance-fallback
```

> Không thêm route cho `baotri.` hay `admin.` — hai host đó ở tunnel khác.

> ⚠️ **Route chỉ hoạt động khi hostname có DNS proxied (orange cloud)** — đúng
> với trường hợp của bạn. Nếu origin của `maihuyhoat.io.vn` là **Cloudflare
> Tunnel của PC**, Route vẫn chạy trước (Worker → `fetch()` → tunnel); khi PC
> tắt, `fetch()` ném lỗi → Worker trả trang bảo trì. **Nhưng hãy kiểm tra bằng
> bước 5** — nếu bạn thấy 502 mặc định của Cloudflare thay vì trang bảo trì,
> nghĩa là DNS đang trỏ thẳng vào tunnel mà chưa qua Worker.
>
> Cách xác minh chắc chắn: `curl -sSI https://maihuyhoat.io.vn/ | grep -i cf-ray`
> rồi so sánh với khi PC tắt — nếu vẫn 502 thì route chưa ăn.

### 4. Deploy

```bash
npx wrangler deploy
```

### 5. Thử

> ⚠️ **Hub này chạy bằng Apache trên host, KHÔNG phải Docker.**
> `docker compose stop app` sẽ báo `service "db" has no container to start`
> vì container `hub-app` chưa từng được tạo (docker-compose.yml có nhưng
> không phải môi trường đang chạy). Dùng `systemctl` mới đúng.

**Kiểm tra code đã deploy chưa (không cần tắt PC):**

```bash
curl -sS https://maihuyhoat.io.vn/__maint-info
# Mong đợi JSON:
# {"version":"2026-12-06b","mode":"redirect","applies_here":true,...}
# Nếu thấy trang 404 của Hub → code Worker CHƯA được deploy.
```

**Kiểm tra redirect thật (cần tắt hub):**

```bash
# 1. Tắt hub (Apache trên host, KHÔNG dùng docker compose)
sudo systemctl stop apache2

# 2. Chờ 3–5 giây để Cloudflare nhận origin chết, rồi thử
curl -sS -o /dev/null -w 'status=%{http_code} redirect=%{redirect_url}\n' \
     https://maihuyhoat.io.vn/
# Mong đợi: status=302 redirect=https://baotri.maihuyhoat.io.vn/

curl -sS -o /dev/null -w '%{http_code}\n' https://maihuyhoat.io.vn/blog
# Mong đợi: 302

curl -sS https://maihuyhoat.io.vn/api/ai/widget/config
# Mong đợi JSON 503: {"ok":false,"error":"Hệ thống đang bảo trì..."}

curl -sS -o /dev/null -w '%{http_code}\n' https://code.maihuyhoat.io.vn/
# Mong đợi: 502 (DMOJ giữ lỗi gốc, KHÔNG bị bảo trì)

curl -sS -o /dev/null -w '%{http_code}\n' https://baotri.maihuyhoat.io.vn/
# Mong đợi: 200 (trang bảo trì trên điện thoại vẫn sống)

# 3. Bật lại
sudo systemctl start apache2

# 4. Kiểm tra đã trở lại bình thường
curl -sS -o /dev/null -w '%{http_code}\n' https://maihuyhoat.io.vn/
# Mong đợi: 200
```

---

## Hành vi của Worker

Luôn **302 redirect** sang `baotri.maihuyhoat.io.vn`.

### Nguyên tắc: route nào có, host đó bảo trì

Worker **không** có danh sách hostname. Host nào bạn thêm route trong dashboard
thì host đó được bảo trì. Vì vậy:

| Host | Có route? | Khi PC tắt |
|---|---|---|
| `maihuyhoat.io.vn` | ✅ nên có | 302 → baotri |
| `www.maihuyhoat.io.vn` | ✅ nếu dùng www | 302 → baotri |
| `code.maihuyhoat.io.vn` (DMOJ) | ✅ cùng máy PC | 302 → baotri |
| `baotri.maihuyhoat.io.vn` | ❌ **đừng thêm** | điện thoại vẫn sống |
| `admin.maihuyhoat.io.vn` | ❌ **đừng thêm** | điện thoại vẫn sống |

> Thêm route cho `baotri.` sẽ khiến trang bảo trì tự redirect vào chính nó
> (vòng lặp). Chỉ cần **không thêm** là an toàn.

| Request | Origin lỗi | Kết quả |
|---|---|---|
| `GET /`, `/blog`, `/ky-thi/*` | 5xx/timeout | **302** → baotri |
| `GET /api/*` | lỗi | **503 JSON** |
| `GET /assets/*` | lỗi | **503** ngắn |
| `POST` (nộp bài…) | lỗi | **503 JSON** |
| Bất kỳ | origin 200/301/302/404 | **nguyên văn** |
| `code.maihuyhoat.io.vn` | lỗi | **302** → baotri | |
| `baotri.` / `admin.` | lỗi | không route → không ảnh hưởng | |

---

## Chi phí

| | Free |
|---|---|
| Request | 100.000/ngày |
| CPU | 10ms/request |

Site của bạn (giáo viên + học sinh) **không thể** vượt 100k/ngày. Nếu vượt,
Worker trả 429 — nhưng lúc đó site thật cũng đã có vấn đề lớn hơn.

---

## Không có HTML, không có nút

Worker **luôn 302**, không bao giờ hiển thị trang HTML có nút "Trang thông tin".
Người dùng thấy trang baotri thật, không thấy trang trung gian.

**Ngoại lệ duy nhất:** nếu kiểm tra thấy `baotri.maihuyhoat.io.vn` **cũng chết**
(HEAD trả ≥500 hoặc không tới được), Worker trả **503** kèm trang tối giản
(không nút, không link) — vì đưa người dùng sang một trang cũng lỗi thì vô nghĩa.

Kiểm tra baotri được **cache 60 giây** để không tạo subrequest mỗi lần tải trang.

---

## Phối hợp với tầng app

| Tình huống | Ai xử lý |
|---|---|
| Hub sống, bạn bấm bảo trì | **Tầng app** (302, đã làm) |
| Hub sống, controller throw | **Tầng app** (302, đã làm) |
| Hub sống, API lỗi | **Tầng app** (503 JSON, đã làm) |
| **PC tắt hẳn** | **Worker** (trang bảo trì) |
| Cloudflare cũng lỗi | không ai cứu được — hiếm |

Worker **không thay** tầng app: khi origin sống, Worker không can thiệp.
