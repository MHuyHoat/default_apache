// Cấu hình công khai của trang — KHÔNG chứa token hay bí mật nào.
// Sửa tệp này rồi tải lại trang, không cần build.
window.PHONE_SITE_CONFIG = {
  siteName: "Mai Huy Hoạt",
  domain: "maihuyhoat.io.vn",
  tagline: "Hub Giáo viên Tin học",
  statusBadge: "Đang bảo trì",
  description:
    "Mình đang nâng cấp hệ thống để chạy ổn định hơn trên máy chủ mới. " +
    "Trang sẽ tự trở lại, bạn không cần làm gì thêm.",
  eta: "Dự kiến hoàn tất: trong hôm nay",
  lastUpdated: "06/12/2026 17:00",
  telegramUrl: "https://t.me/HoatMayaBot?start=web",
  botUsername: "HoatMayaBot",
  checkIntervalSeconds: 60,
  sessionStorageKey: "mhh.chat.session",
  // Bật SSE nếu hạ tầng cho phép giữ kết nối; mặc định dùng polling nhẹ.
  useSSE: false
};
