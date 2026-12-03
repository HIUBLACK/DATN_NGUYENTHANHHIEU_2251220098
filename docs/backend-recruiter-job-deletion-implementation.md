# Giai đoạn 3.8A — Xóa mềm và khôi phục tin tuyển dụng

Đã triển khai và áp dụng migration ngày 30/11/2026 trên MariaDB 11.5.2. Cơ sở dữ liệu vẫn có 29 bảng.

## Schema đã xác minh

`db_job` chạy MariaDB 11.5.2 và có 29 bảng. `jobs` chưa có `deleted_at` hay cột người xóa. Trạng thái hiện tại gồm `draft`, `open`, `paused`, `closed`, `blocked`. Khóa ngoại tới phiên bản công khai bảo đảm phiên bản thuộc đúng tin.

`job_versions.review_status` hiện nhận `draft`, `pending`, `approved`, `rejected`. Phiên bản `pending` chiếm vị trí chờ duyệt qua cột sinh `pending_slot`. `job_moderation_logs` ghi quyết định duyệt/từ chối với `admin_id` bắt buộc. `activity_logs` có `actor_id` và dữ liệu trước/sau, nhưng CHECK `audit_check_2` chưa cho ghi xóa hoặc khôi phục.

## Migration đã duyệt

File `database/migrations/2026_11_30_110000_add_recruiter_job_soft_deletion.php`.

| Thành phần | Thay đổi |
| --- | --- |
| `jobs` | Thêm `deleted_at DATETIME(6) NULL` và index `(company_id, deleted_at, id)` cho danh sách tin hoạt động và đã xóa. |
| `job_versions` | Mở rộng `jv_check_10` và `jv_check_12` để nhận `cancelled` với `reviewed_at = NULL`. Giữ CHECK nội dung `jv_check_11`, ngày `submitted_at` và cột sinh `pending_slot`. |
| `activity_logs` | Mở rộng `audit_check_2` để nhận `job.delete` và `job.restore`. Log lúc xóa ghi phiên bản chờ duyệt đã hủy nếu có. |

Log `job.delete` gần nhất ghi người xóa qua `actor_id`. Khôi phục kiểm tra log này cùng quyền sở hữu hiện tại trong transaction. Phương án giữ 29 bảng và chỉ thêm một cột. Các khóa ngoại và `job_moderation_logs` được bảo toàn.

## Luồng và giao diện

- Xóa và khôi phục dùng thứ tự khóa hiện có `User → Company → Job → JobVersion`. Kiểm tra lại quyền, trạng thái và phiên bản bản ghi sau khi khóa để xử lý request cũ/lặp và tranh chấp với ứng tuyển hoặc kiểm duyệt.
- Khi xóa, ghi `deleted_at`. Nếu có phiên bản chờ, chuyển `pending → cancelled`, giữ nguyên nội dung và ngày gửi. Admin vẫn xem được lịch sử, còn danh sách chờ duyệt và thao tác approve/reject kiểm tra tin đã xóa.
- Khi khôi phục, đặt tin đã duyệt về `paused`, tin chưa từng duyệt về `draft`. Phiên bản đã hủy nằm trong lịch sử. Tuyến chỉnh sửa tạo bản nháp mới khi cần gửi lại. Published pointer và hạn ứng tuyển giữ nguyên.
- Lọc `deleted_at IS NULL` ở luồng công khai và truy vấn hoạt động liên quan. Recommendation dùng truy vấn công khai cho danh sách và kết quả. Việc làm đã lưu của Ứng viên hiển thị tin không còn khả dụng. Dùng bộ lọc tường minh để các quan hệ từ Application, Evaluation và Conversation tiếp tục tải được Job lịch sử.
- Job Analysis kiểm tra lại điều kiện và token trước khi ghi. Giữ kết quả AI đã hoàn thành, xử lý tác vụ chờ/đang chạy của tin đã xóa. AI Evaluation của hồ sơ đã nộp tiếp tục dùng snapshot và JobVersion theo quyền hiện hành.
- Tích hợp qua `RecruiterJobController`, `RecruiterJobService`, `JobPolicy`, route `DELETE` và route `POST` khôi phục. Giữ middleware, CSRF và throttle. Trang quản lý có modal **Xóa** và mục **Đã xóa** với ngày xóa, nút xem và khôi phục.

## File và routes

- `routes/recruiter.php` và `RecruiterJobController` bổ sung `recruiter.job-delete` (`DELETE /nha-tuyen-dung/quan-ly/tin-tuyen-dung/{job}`) và `recruiter.job-restore` (`POST /nha-tuyen-dung/quan-ly/tin-tuyen-dung/{job}/khoi-phuc`).
- `RecruiterJobService`, `JobPolicy`, `Job`, `JobReviewStatus` và `JobInput` xử lý trạng thái, phân quyền, bộ lọc và audit. `jobs.blade.php`, `job-detail.blade.php`, badge và nút khôi phục dùng chung hiển thị ngày xóa và các thao tác.
- `PublicJobService`, `SavedJobService`, dashboard và truy vấn kiểm duyệt sử dụng trạng thái xóa. `JobModerationService` chặn quyết định tới từ form cũ. Admin còn xem được tin và audit trong trang quản trị.
- `AIJobAnalysisService` hủy token chưa hoàn thành. Khi khôi phục, chỉ phiên bản đã duyệt được trỏ bởi published pointer và đã bị ngắt vì xóa mới xếp hàng phân tích lại sau commit. Kết quả AI đã hoàn thành và lịch sử ứng tuyển được giữ.

## Hướng dẫn sử dụng

Recruiter mở **Quản lý tin tuyển dụng → Xóa → Xác nhận**. Để lấy lại tin, vào **Đã xóa → Khôi phục**. Tin đã duyệt phải được mở lại thủ công nếu vẫn đủ điều kiện. Tin có yêu cầu duyệt bị hủy có thể gửi lại từ trang **Chỉnh sửa**. Hệ thống tạo phiên bản mới và giữ phiên bản đã hủy trong lịch sử.

## Kết quả kiểm thử và triển khai

| Kiểm tra | Kết quả |
| --- | --- |
| Schema MariaDB riêng | 42 kiểm tra đạt. Hai kết nối xác nhận ứng tuyển và duyệt phải chờ khóa xóa; khi giao dịch xóa đã commit, cả hai bị chặn. |
| Backend 3.8A và hồi quy | 84 test đạt, 1 test Ollama thật được bỏ qua theo chế độ chạy mặc định. 1.128 assertions. Kiểm tra bao gồm quyền truy cập, form cũ, gửi lại tin, CV snapshot, ghi chú, lịch sử, chat, Recommendation và phản hồi mô phỏng của Ollama đang chạy. |
| Model và ràng buộc enum | 7/7 test đạt, 330 assertions. |
| Hộp thoại gửi duyệt | 6/6 test JavaScript đạt, gồm gửi lại tin có yêu cầu duyệt đã hủy mà nội dung giữ nguyên. |

Chỉ chạy migration 3.8A trên `db_job` sau khi kiểm thử đạt. Kiểm tra sau migration xác nhận cả 29 bảng còn đủ, tin hiện có chưa bị đánh dấu xóa và số bản ghi tin, phiên bản, hồ sơ, việc làm đã lưu, kết quả AI, cuộc trò chuyện và tin nhắn đều giữ nguyên.

## Thời hạn khôi phục kể từ 01/12/2026

- Tin xuất hiện trong mục **Đã xóa** khi `deleted_at` lớn hơn mốc UTC hiện tại trừ 30 ngày. Đúng thời điểm xóa cộng 30 ngày, tin rời danh sách và yêu cầu khôi phục trực tiếp bị từ chối. Chuỗi truy vấn giữ đủ 6 chữ số microsecond của MariaDB.
- `RecoveryWindow` dùng chung với hồ sơ ứng tuyển. `RecruiterJobController` lọc danh sách, `JobPolicy` kiểm tra thời hạn khi hiển thị nút và khi `RecruiterJobService` đã khóa bản ghi trong transaction. Xóa lặp giữ thời điểm cũ. Khôi phục rồi xóa lại mở cửa sổ mới.
- `jobs.blade.php` và `recovery-days.blade.php` hiển thị ngày xóa và số ngày còn lại làm tròn lên. Cảnh báo xuất hiện khi còn tối đa 3 ngày. Modal xác nhận nêu rõ hạn 30 ngày.
- Hết hạn chỉ ảnh hưởng đến danh sách và quyền khôi phục phía Recruiter. Quyền xem chi tiết và lịch sử hiện có vẫn áp dụng cho Recruiter, Candidate và Admin. Không cần migration, lịch chạy định kỳ hay xóa dữ liệu.
- Kiểm thử hồi quy trên MariaDB riêng đạt 85 test, 1.155 assertions. Một bài thử Ollama thật được bỏ qua theo cấu hình mặc định. Carbon mô phỏng trước, đúng và sau hạn một microsecond. Đã xác nhận xóa lặp giữ mốc cũ, xóa lại sau khôi phục sinh mốc mới, Admin vẫn xem tin đã hết hạn và các hồi quy kiểm duyệt, ứng tuyển, AI, nhắn tin đạt.
