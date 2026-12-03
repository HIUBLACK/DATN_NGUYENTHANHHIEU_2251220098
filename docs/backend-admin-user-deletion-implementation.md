# Giai đoạn 3.8C — Admin xóa mềm và khôi phục tài khoản

Đã khảo sát MariaDB và mã nguồn. Chờ duyệt phương án schema trước khi triển khai.

## Schema đã xác minh

`db_job` chạy MariaDB 11.5.2 với 29 bảng. Migration mới nhất là `2026_11_30_120000_add_recruiter_archive_to_applications`. Thời hạn khôi phục 30 ngày của 3.8A/3.8B chỉ áp dụng cho Nhà tuyển dụng.

`users` chưa có `deleted_at`. Trạng thái chỉ nhận `active` và `locked`. Email và `google_subject` có UNIQUE. `activity_logs` đã có `actor_id`, `subject_type`, `subject_id`, `reason` và dữ liệu trước/sau. CHECK `audit_check_2` hiện chỉ cho thao tác `user.lock` và `user.unlock` đối với người dùng. `sessions` có index `user_id`, `password_reset_tokens` dùng email làm khóa chính.

## Migration đề xuất

| Thành phần | Thay đổi |
| --- | --- |
| `users` | Thêm `deleted_at DATETIME(6) NULL` theo UTC và index `(role, deleted_at, id)` để lọc danh sách quản lý. Thêm CHECK bảo đảm bản ghi có `deleted_at` thuộc Candidate/Recruiter và ở trạng thái `locked`. |
| `activity_logs` | Mở rộng `audit_check_2` cho `user.delete` và `user.restore`, giữ nguyên danh sách hành động của công ty và tin tuyển dụng. Mở rộng `audit_check_5` để bắt buộc lý do `user.delete`. |

Chỉ thêm một cột, giữ 29 bảng. Dùng `activity_logs.actor_id` và `reason` để ghi người thao tác và lý do. Giữ email, Google subject, khóa ngoại, phiên bản và dữ liệu cũ.

## Luồng triển khai dự kiến

- `UserPolicy` và `AdminStatusService` tái sử dụng quyền Admin active, kiểm tra người dùng đích và khóa User theo ID trong transaction. Đổi `deleted_at` và `status` cùng với audit, thu hồi database sessions, remember token và password-reset token. So sánh audit ID hiện hành để chặn thao tác lặp hoặc form cũ. Dùng lần xóa gần nhất trong audit làm mốc thu hồi phiên xác thực để request đã bắt đầu trước khi xóa không phục hồi phiên cũ sau khi mở khóa.
- Tài khoản xóa mềm luôn `locked`. Admin khôi phục bằng cách bỏ `deleted_at`, giữ `locked` và ghi audit. Tài khoản còn dấu xóa không thể mở khóa. Sau khi khôi phục, Admin có thể mở khóa riêng qua luồng hiện có. Chỉ công ty và tin thỏa điều kiện công khai hiện tại mới có thể xuất hiện khi đã mở khóa, bao gồm điều kiện tin chưa xóa, chưa hết hạn và không bị chặn.
- Lọc danh sách bằng điều kiện tường minh, giữ các quan hệ lịch sử truy cập được theo quyền hiện hành. Đăng nhập bằng mật khẩu, Google, reset mật khẩu và liên kết Google kiểm tra tài khoản sau khi khóa. Giữ các bản ghi xóa trong kiểm tra trùng email/subject, kể cả callback liên kết Google khi email Google đã thuộc tài khoản xóa mà tài khoản đó chưa có subject.
- Dùng cùng điều kiện sống của tài khoản ở truy vấn công ty/tin công khai, Candidate Application và Recommendation. Messaging vẫn dùng quyền hiện tại của mỗi bên. Xóa khóa các thao tác mới của tài khoản; lịch sử của bên còn quyền vẫn đọc được. Thao tác xóa tài khoản không chuyển trạng thái ứng tuyển và không gửi email từ chối.
- Rà soát `AIResumeAnalysisService`, `AIJobAnalysisService`, `AIRecommendationService` và `AIApplicationEvaluationService`. Dưới khóa nghiệp vụ, vô hiệu token của tác vụ chưa hoàn thành liên quan tới tài khoản. Kiểm tra điều kiện tài khoản và token lúc nhận việc và trước khi ghi; kiểm tra lại nguồn JD công khai khi lưu Recommendation. Screening không được ghi quyết định nếu quyền mất trong lúc chấm. Giữ nguyên kết quả đã hoàn thành, CV snapshot và lịch sử.

## Điểm tích hợp và giao diện

`AdminManagementService` lọc danh sách mặc định và mục **Đã xóa**. `AdminManagementController` và `routes/admin.php` dự kiến thêm `POST /admin/nguoi-dung/{id}/xoa` và `POST /admin/nguoi-dung/{id}/khoi-phuc` với middleware Admin, CSRF và throttle. Tái sử dụng danh sách Blade/Bootstrap và lịch sử quản trị. Modal **Xóa tài khoản** yêu cầu lý do và mô tả tác động với doanh nghiệp/tin đang công khai của Recruiter. Mục **Đã xóa** hiển thị thời điểm xóa, trạng thái và nút **Khôi phục**. Quyền xem CV snapshot, ghi chú nội bộ và tin nhắn của Admin giữ như hiện hành.

## Kiểm thử và sử dụng

Sau khi duyệt, chạy các nhóm kiểm thử quyền và audit, Auth/Google/password reset/session, công khai và ứng tuyển, bảo toàn lịch sử, tranh chấp và Queue AI trên MariaDB test riêng. Chạy tuần tự các suite dùng chung fixture. Lần khảo sát này chỉ đọc schema và mã nguồn.

Sau triển khai, vào **Quản lý người dùng → Xóa**, nhập lý do và xác nhận. Để lấy lại tài khoản, mở **Đã xóa → Khôi phục**. Tài khoản trở về trạng thái **Bị khóa** cho đến khi Admin mở khóa riêng.
