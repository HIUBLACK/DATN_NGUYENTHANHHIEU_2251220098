# Giai đoạn 3.8B — Lưu trữ và khôi phục hồ sơ ứng tuyển

Đã triển khai và áp dụng migration vào `db_job` ngày 30/11/2026. Tính năng lưu trữ chỉ áp dụng cho Nhà tuyển dụng.

## Schema và migration

Trước 3.8B, `db_job` trên MariaDB 11.5.2 có 29 bảng. `applications` chưa có trường lưu trữ. `withdrawn_at` biểu thị thời điểm Ứng viên rút đơn. `public_id` có UNIQUE. Index `(job_id, status, applied_at, id)` tiếp tục phục vụ lọc theo trạng thái.

- Thêm `applications.recruiter_archived_at DATETIME(6) NULL`, mặc định `NULL`. `NULL` là hồ sơ hiển thị trong danh sách mặc định, thời điểm khác `NULL` là hồ sơ đã lưu trữ. Dữ liệu hiện có vẫn nằm trong danh sách mặc định.
- Migration `2026_11_30_120000_add_recruiter_archive_to_applications.php` thêm index `app_recruiter_archive_idx (job_id, recruiter_archived_at, applied_at, id)` để hỗ trợ lọc hồ sơ theo tin và phân trang. Rollback chỉ được thực hiện khi không còn hồ sơ lưu trữ.
- Giữ 29 bảng, khóa ngoại và trạng thái ứng tuyển hiện hành. Kiểm tra điều kiện trạng thái tại Service dưới khóa bản ghi, cùng `ApplicationPolicy`.

## Luồng và file triển khai

- `Application`, `ApplicationPolicy` và `RecruiterApplicationService` bổ sung timestamp, quyền và thao tác lưu trữ/khôi phục. Chỉ chủ doanh nghiệp đang hoạt động được thao tác với hồ sơ `hired`, `rejected`, `withdrawn`. Dùng `lockOwned()` theo thứ tự người dùng → doanh nghiệp → tin → hồ sơ. Kiểm tra lại quyền và trạng thái sau khi khóa. Yêu cầu lặp cùng trạng thái xử lý an toàn, kiểm tra dấu thời gian để chặn yêu cầu cũ làm đảo thao tác mới.
- `RecruiterApplicationController`, `RecruiterApplicationRequest` và `routes/recruiter.php` thêm `POST /nha-tuyen-dung/quan-ly/ho-so/{id}/luu-tru` và `POST /nha-tuyen-dung/quan-ly/ho-so/{id}/khoi-phuc`. Hai route tên `recruiter.application-archive` và `recruiter.application-restore` dùng `public_id` UUID, middleware Recruiter, CSRF, throttle và khóa phiên. Backend chỉ nhận dấu thời gian kiểm tra phiên bản, quyền và trạng thái lấy từ dữ liệu đã khóa.
- `applications.blade.php` và bảng dùng chung `application-table.blade.php` bổ sung nút **Lưu trữ**, modal xác nhận, thời điểm lưu trữ và nút **Khôi phục**. Mục **Đã lưu trữ** giữ bộ lọc trạng thái, tin, điểm AI và phân trang. `RecruiterJobController` áp dụng cùng chế độ ở tab **Hồ sơ ứng tuyển** của chi tiết tin, kể cả tin đã xóa mềm.

## Ảnh hưởng và kiểm thử

- Chỉ giới hạn truy vấn danh sách quản lý Recruiter. `owned()` vẫn phục vụ chi tiết, tải CV và polling. Dashboard giữ số liệu lịch sử. Ứng viên và Admin tiếp tục xem hồ sơ theo quyền hiện hành.
- Lưu trữ giữ nguyên trạng thái, CV snapshot, lịch sử, điểm AI, ghi chú và tin nhắn. Nhánh lưu trữ không gọi luồng đổi trạng thái hay gửi email/thông báo. AI Auto Refresh chỉ cập nhật vùng điểm và trạng thái của dòng hiện có, còn danh sách và phân trang lấy từ truy vấn đã lọc. Luồng AI Screening tiếp tục xử lý hồ sơ `applied` theo quy tắc hiện hành.

## Kết quả kiểm thử và triển khai

- 50/50 test nghiệp vụ đạt, 780 assertions, và 7/7 test Model đạt, 330 assertions. Các bộ kiểm thử MariaDB 11.5.2 chạy tuần tự trên database riêng. `EXPLAIN` xác nhận index mới là một lựa chọn cho truy vấn hồ sơ lưu trữ theo tin.
- Đã kiểm tra hồ sơ thuộc tin đã xóa mềm, quyền xem của Admin và Candidate, dữ liệu CV/điểm AI/tin nhắn, thông báo, dashboard, phân trang và thao tác lặp. Edge headless xác minh polling AI hiện có qua fixture.
- Sau khi áp dụng migration, `db_job` còn đủ 29 bảng. Đã xác minh cột và index mới, đối chiếu hash của toàn bộ dữ liệu cũ trong 5 hồ sơ ứng tuyển và xác nhận cả 5 vẫn nằm trong danh sách mặc định.

## Hướng dẫn sử dụng

Trong **Hồ sơ ứng tuyển**, chọn **Lưu trữ** và xác nhận. Để đưa hồ sơ về danh sách mặc định, chọn **Đã lưu trữ** trong bộ lọc **Danh sách quản lý**, áp dụng bộ lọc rồi chọn **Khôi phục**. Tab **Hồ sơ ứng tuyển** trong chi tiết từng tin có cùng thao tác.

## Thời hạn khôi phục kể từ 01/12/2026

- Hồ sơ xuất hiện trong **Đã lưu trữ** khi `recruiter_archived_at` lớn hơn mốc UTC hiện tại trừ 30 ngày. Đúng thời điểm lưu trữ cộng 30 ngày, hồ sơ rời danh sách và yêu cầu khôi phục trực tiếp bị từ chối. Điều kiện dùng đủ 6 chữ số microsecond và áp dụng cả trong tab hồ sơ của từng tin.
- `RecoveryWindow` dùng chung với tin tuyển dụng. `RecruiterApplicationService` lọc danh sách và gọi `ApplicationPolicy::restoreArchive()` sau khi khóa bản ghi. Lưu trữ lặp giữ mốc cũ. Khôi phục rồi lưu trữ lại mở cửa sổ mới.
- `application-table.blade.php`, `application-archive-modal.blade.php` và `recovery-days.blade.php` hiển thị ngày lưu trữ, số ngày còn lại làm tròn lên, cảnh báo khi còn tối đa 3 ngày và hạn 30 ngày trong modal.
- Quyền xem chi tiết, lịch sử, CV và tin nhắn, quyền giám sát của Admin, AI và thống kê tiếp tục hoạt động theo nghiệp vụ hiện có. Không cần migration, lịch chạy định kỳ hay xóa dữ liệu.
- Kiểm thử hồi quy trên MariaDB riêng đạt 52/52 test, 833 assertions. Carbon mô phỏng mốc trước, đúng và sau hạn một microsecond. Các bài kiểm thử cũng xác nhận lưu trữ lặp giữ mốc cũ, lưu trữ lại sau khôi phục sinh mốc mới, hồ sơ hết hạn rời cả hai danh sách Recruiter, còn Admin và Candidate vẫn xem được hồ sơ theo quyền.
