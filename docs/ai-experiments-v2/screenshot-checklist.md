# Danh sách màn hình cần chụp

Chưa chụp tự động: môi trường không có Playwright. Các tài khoản fixture chỉ sống trong database test và đã được runner dọn; không dùng tài khoản production để tái dựng minh chứng này. ID của Candidate/Recruiter/Admin trong outputs/test-actors.json; không có mật khẩu production trong báo cáo.

Để chụp tương tác, cần một môi trường test giữ lại dữ liệu và cấu hình storage riêng; runner hiện tại không giữ database. Không trỏ website chính vào các file test. Các ảnh chưa chụp không được trình bày như bằng chứng đã có.

| Vai trò/tài khoản thử | CV/Job | Thao tác và màn hình | Trạng thái |
|---|---|---|---|
| Recruiter fixture | JOB01 | Form tạo tin, xem trước và gửi duyệt | Chưa chụp |
| Admin fixture | JOB01 | Chi tiết phiên bản pending, phê duyệt | Chưa chụp |
| Recruiter fixture | JOB12 | Kỹ năng/alias sau AI, catalog_evidence nếu có | Chưa chụp |
| Recruiter fixture | JOB07, JOB09 | Phân tích thất bại, thông báo và số lần retry | Chưa chụp |
| Recruiter fixture | JOB11 | Completed nhưng chưa đủ dữ liệu kỹ năng | Chưa chụp |
| Recruiter fixture | JOB13 | Semantic-only do kỹ năng ngoài danh mục | Chưa chụp |
| Candidate thứ nhất | CV01–CV10 | Danh sách CV, CV chính, AI completed | Chưa chụp |
| Candidate thứ nhất | CV06, CV10 | PDF scan và kết quả OCR/AI | Chưa chụp |
| Candidate thứ hai | CV11, CV12 | PDF mixed, đổi CV chính | Chưa chụp |
| Candidate | CV01–JOB01 | Gợi ý việc làm, điểm Semantic/Skill/tổng | Chưa chụp |
| Candidate/Recruiter | CV01, CV06, CV10, CV11 | Ứng tuyển, CV snapshot, điểm Evaluation | Chưa chụp |
| Recruiter | Hồ sơ test | Cài đặt Screening bật/tắt/ngưỡng, hồ sơ thiếu điểm | Chưa chụp |

Có thể đưa bảng CSV/JSON và trích log thật vào báo cáo ngay; ảnh UI cần bổ sung sau, không tạo ảnh mô phỏng để thay minh chứng thực nghiệm.
