# Triển khai schema VIEJOB AI — 15/11/2026

## Kết quả

Đã triển khai schema vào `db_job`, MariaDB 11.5.2/InnoDB: **24 bảng nghiệp vụ + 8 bảng hạ tầng**, đúng [thiết kế](database-design.md) và [ERD](database-erd.mmd). Ba migration gốc giữ nguyên; 26 migration mới thuộc batch 2, tổng 29 migration đã ghi nhận.

- Đổi bảng queue `jobs` thành `queue_jobs` trước khi tạo bảng tin tuyển dụng `jobs`.
- Cấu hình queue mặc định dùng `queue_jobs`, dispatch sau commit; `.env.example` có DB_QUEUE_TABLE. Không thay `.env` hiện tại vì không có override bảng queue cũ.
- Thêm PK, FK đơn/phức hợp, UNIQUE, index, CHECK và hai generated columns STORED theo thiết kế.
- Thêm FK published version sau khi đủ hai bảng; FK sessions sau kiểm tra không có user mồ côi.
- Không thêm/bỏ bảng ngoài danh sách đã duyệt. Không import dữ liệu demo, chạy Seeder, sửa Model hay nối giao diện vào database trong đợt schema này.

## Sao lưu và kiểm chứng

Bản sao trước DDL: `storage/app/private/database-backups/20261115_113159/before-migration.sql`. Manifest kiểm chứng nằm cùng thư mục. Đây là thư mục private bị Git bỏ qua; không chia sẻ SQL dump vì có thể chứa session/cache. Không thay file CV/ảnh của dự án.

Đã restore bản sao vào database ngẫu nhiên riêng, đối chiếu số dòng và SHA-256 dữ liệu nền. Đã so sánh SHOW CREATE TABLE của cả 32 bảng với một bản restore được migrate độc lập; các định nghĩa khớp, bỏ qua bộ đếm AUTO_INCREMENT. Dữ liệu nền trước triển khai được giữ nguyên. Database diễn tập đã được dọn; website đã ra khỏi maintenance.

### Sự cố đã xử lý

1. CLI MariaDB trên Windows gặp TLS khi kết nối local: chỉ tắt TLS đối với loopback trong công cụ backup; không áp dụng cho host từ xa.
2. Server báo `Cannot load from mysql.proc` khi dump stored routines. Bản sao bao gồm bảng và triggers, **không bao gồm stored routines**. Không tự sửa system tables MariaDB. Cần kiểm tra việc nâng cấp system tables của server trước vận hành; lỗi này không được coi là đã khắc phục.
3. Kết nối diễn tập từng giữ `name=mysql` từ cấu hình runtime, khiến DDL chạy vào nguồn nhưng migration history ghi ở bản diễn tập. Đã bỏ thuộc tính name khi tạo kết nối riêng, kiểm tra cả tên kết nối và database. Sau đối chiếu đầy đủ 32 schema và dữ liệu nền với bản backup, chỉ đồng bộ 26 dòng migration history còn thiếu vào nguồn, không chạy lại CREATE TABLE hoặc reset database. Đã bổ sung kiểm thử deployment bằng tiến trình riêng, xác nhận database nguồn và migration history không thay đổi khi chạy trên database test.

## Kiểm thử

```powershell
php tests/Database/mariadb-schema.php
php tests/Database/deployment.php
php artisan test --compact
```

- Schema suite: 36 assertions trên MariaDB 11.5.2, fresh install, giữ payload/attempts queue, kiểm tra JSON ảnh, CHECK trạng thái/điểm, FK revision/owner/cùng tin, UNIQUE AI, hai generated slots, tranh chấp CV chính bằng hai kết nối, rollback bảng nghiệp vụ trống và migrate lại.
- Deployment suite: dựng baseline riêng, backup/restore và migrate đủ 32 bảng, giữ queue sentinel, xác nhận không tác động bảng/lịch sử migration của database nguồn.
- Hồi quy ứng dụng: 21 tests, 393 assertions.

Các suite database tạo database tên ngẫu nhiên theo prefix riêng, không dùng migrate:fresh/RefreshDatabase trên `db_job`. Tài khoản chạy test cần quyền tạo/xóa database test. Deployment suite sử dụng maintenance ngắn trong ứng dụng; chạy khi không có worker/producers, không chạy trên hệ thống đang phục vụ người dùng thật.

## Giới hạn của giai đoạn schema và bước tiếp theo

Migration bảo vệ **tối đa một CV chính**, không tự bảo đảm **phải có một CV chính khi còn CV hoạt động**. Composite FK bảo vệ published version thuộc đúng job, không tự kiểm tra version đã được Admin duyệt. Hai quy tắc này, không chuyển nhóm của chuyên môn đã được tham chiếu, quyền owner/role, trạng thái công khai, immutable snapshot và xử lý AI cần Service/Policy/Job trong giai đoạn nối backend; chưa được tuyên bố đã hoạt động chỉ nhờ schema.

Chưa bật Remember-me, xác nhận kỹ năng CV hoặc AI thật. Giao diện vẫn sử dụng dữ liệu demo hiện có. Tiếp theo là Model/relations/casts, Service/Policy và các test nghiệp vụ, sau đó nối từng luồng giao diện. Chính sách retention/xóa/ẩn danh tại mục 13.1 thiết kế phải được hoàn thiện trước dùng dữ liệu cá nhân thật.

## Vận hành migration

### Đơn giản hóa hồ sơ doanh nghiệp — 18/11/2026

Theo phê duyệt mới, đã chạy `2026_11_18_120000_simplify_company_profile` trên db_job qua `database/deploy-company-profile.php --apply`. Thêm companies.work_environment TEXT NULL + CHECK ≤3000; xóa sáu cột short_name, short_description, founded_year, benefits, technologies, cover_image_path cùng CHECK cũ liên quan. Vẫn 32 bảng, không đổi PK/FK/index. Chỉ companies bị thay đổi cấu trúc; quyền lợi trong job_versions không thay đổi.

Backup đầy đủ trước khi bỏ cột: `storage/app/private/database-backups/20261118_145159_company_profile/before-migration.sql`. Đã restore kiểm chứng, diễn tập up/down/up và so sánh hash toàn bộ dữ liệu trên các cột được giữ lại; không thay đổi dữ liệu ngoài phạm vi. Manifest lưu cạnh backup. Ứng dụng đã thoát maintenance; database tạm đã dọn. Down không thể tự phục hồi nội dung cột đã bỏ và bị chặn nếu work_environment có dữ liệu. Chi tiết và kiểm thử tại backend-company-implementation.md mục 14.

### Bản nháp tin tuyển dụng — Giai đoạn 3.2, 18/11/2026

Đã áp dụng `2026_11_17_100000_allow_incomplete_job_drafts.php` lên `db_job` theo phương án A được phê duyệt. Chỉ đổi 13 cột nội dung `job_versions` sang nullable và điều chỉnh CHECK tương ứng; giữ kiểu dữ liệu, PK/FK/UNIQUE, generated pending_slot, 24 bảng nghiệp vụ + 8 bảng hạ tầng. Không tạo dữ liệu thử hoặc seed danh mục trên database chính.

Triển khai bằng `php database/deploy-job-drafts.php --apply`: kiểm tra dữ liệu, maintenance, backup riêng tư, restore sang database tạm, đối chiếu schema/count/hash từng bảng, diễn tập up/down/up rồi mới chạy đúng migration trên nguồn. Backup: `storage/app/private/database-backups/20261118_043458_job_drafts/before-migration.sql`; bằng chứng hash trước/sau và restore nằm trong `manifest.json` cùng thư mục. Không đưa SQL backup lên Git hoặc thư mục public.

Kết quả triển khai: PASS, vẫn 32 bảng; mọi dữ liệu giữ nguyên, chỉ bảng migrations có thêm đúng bản ghi migration mới. Database restore tạm đã được xóa; ứng dụng đã thoát maintenance. Trước triển khai, bộ kiểm thử MariaDB riêng đạt 122 tests / 1732 assertions, JavaScript đạt 13 tests. Báo cáo chức năng và xác minh sau triển khai: `backend-jobs-implementation.md`.

Rollback từ chối nếu còn nháp có NULL; không tự lấp dữ liệu hay xóa nháp. Chỉ rollback khi ngừng ghi: MariaDB yêu cầu tháo/dựng lại nguyên FK chuyên môn khi đổi về NOT NULL. Công cụ triển khai dùng đường dẫn MariaDB CLI XAMPP của máy hiện tại; không dùng để reset hoặc chạy lại migration đã áp dụng.

### Bổ sung trạng thái mật khẩu Giai đoạn 2.2

Người dùng đã phê duyệt và migration `2026_11_17_000000_add_has_local_password_to_users_table.php` đã được áp dụng vào db_job sau kiểm thử riêng. Thêm has_local_password nullable + CHECK NULL/0/1, không thêm bảng (vẫn 32). Backfill 2 User không Google thành true; giữ 2 User có Google cũ ở NULL, không suy đoán false từ hash hoặc subject. Các trường User cũ được đối chiếu trước/sau và giữ nguyên. down() chặn nếu tồn tại User để bảo toàn phân loại. Thiết kế/ERD cập nhật; các luồng cập nhật cờ và Google re-auth setup được mô tả tại backend-auth-implementation.md mục 11.

### Bổ sung Google OAuth ngày 16/11/2026

Sau phê duyệt của người dùng, đã áp dụng riêng migration `2026_11_16_210000_add_google_subject_to_users_table.php` vào db_job. Thêm `users.google_subject VARCHAR(255) ASCII COLLATE ascii_bin NULL` và UNIQUE `users_google_subject_unique`; không thêm bảng, vẫn 32 bảng. Các trường dữ liệu User cũ được so sánh trước/sau và giữ nguyên. Không backfill Google subject theo email. User Model ẩn subject, không cho mass assignment.

Diễn tập up/down/up trên MariaDB tách biệt và bộ Auth/Models đạt 73 tests / 1177 assertions trước triển khai. down() chặn khi có bất kỳ Google identity đã liên kết, nhằm tránh làm mất phương thức đăng nhập. Không dùng script baseline deploy-schema.php để triển khai bổ sung này. Báo cáo chi tiết nằm tại backend-auth-implementation.md, mục 9.

### Công cụ baseline hiện có

`database/deploy-schema.php --apply` dành cho một bản baseline chưa nâng cấp: kiểm tra schema, maintenance, backup, restore kiểm chứng, diễn tập và migrate. Script có đường dẫn CLI XAMPP cố định cho môi trường Windows hiện tại; phải kiểm tra lại khi triển khai máy khác. Script từ chối chạy lại khi đã có queue_jobs. Không dùng script để reset dữ liệu.

`down()` của migration mới từ chối drop bảng có dữ liệu; rollback không phải phương án vận hành sau có dữ liệu thật. Ưu tiên forward migration đã duyệt. Không chạy migrate:fresh, không sửa migration đã triển khai, không rename queue về jobs khi bảng tin còn tồn tại. Lỗi DDL có thể để lại schema từng phần vì implicit commit; giữ maintenance để kiểm tra thay vì retry mù.

## Cập nhật danh mục vị trí ngày 19/11/2026

Đã triển khai danh mục Vị trí công việc, một lĩnh vực, 34 tỉnh/thành phố; bỏ ô kinh nghiệm và chọn nhóm nghề trong form Recruiter. Database hiện có 33 bảng. Chi tiết schema, nghiệm thu và backup: [phương án đã chốt](job-catalog-update-proposal.md) và mục 8 của báo cáo **các thay đổi của tôi.md**. Kiểm thử MariaDB riêng: 138 tests, 2.144 assertions đạt. Các mô tả 32 bảng và form cũ phía trên là lịch sử trước cập nhật này.
## Dọn cột không sử dụng ngày 30/11/2026

Migration `2026_11_30_100000_remove_unused_business_columns` xử lý đúng ba cột đã được duyệt. Thiết kế giữ 29 bảng, tính cả `conversations` và `messages` đã bổ sung ở giai đoạn nhắn tin.

| Thay đổi | Lý do |
| --- | --- |
| Bỏ `resume_skills.confidence_score` và `rs_check_1` | Luồng phân tích CV không ghi điểm tin cậy vào cột này. Matching vẫn dùng kỹ năng theo đúng revision. |
| Bỏ `companies.slug` và index UNIQUE `co_uq_2` | Công ty được tra cứu bằng `public_id`. Service tạo công ty bỏ bước sinh slug. |
| Bỏ `recommendation_runs.error_message` | Luồng gợi ý đã dùng `error_code`. Bỏ đoạn đặt lại cột về NULL. |

Đã cập nhật `CompanyService`, `AIRecommendationService`, hai Model liên quan và dữ liệu kiểm thử. Các migration cũ được giữ để tái tạo đúng lịch sử schema. Migration mới chỉ chạy theo chiều tiến vì rollback không khôi phục được giá trị đã bỏ.

**Kiểm thử MariaDB 11.5.2 trên database riêng**

- Schema cài mới và ràng buộc — 36 kiểm tra đạt.
- Model và quan hệ — 7/7 test đạt, 330 assertions.
- Hồ sơ doanh nghiệp, địa chỉ, tuyển dụng và phân quyền — 45/45 test đạt, 7.248 assertions.
- Phân tích CV, Matching, Recommendation và đánh giá hồ sơ — 51/51 test đạt, 578 assertions.

Hai bộ kiểm thử nghiệp vụ đã được chạy lại tuần tự vì chạy đồng thời khiến chúng dùng chung thư mục lưu ảnh/CV giả lập. Kết quả trên là của lần chạy tuần tự.

**Xác minh sau triển khai** — Đã chạy đúng migration này trên `db_job`, xác nhận ba cột đã được bỏ và danh sách 29 bảng giữ nguyên. So sánh SHA-256 dữ liệu các cột còn lại trước và sau migration cho thấy 1 hồ sơ doanh nghiệp, 16 lượt gợi ý và 101 bản ghi kỹ năng CV đều được bảo toàn.
