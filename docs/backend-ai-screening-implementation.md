# Giai đoạn 3.6G — Cài đặt sàng lọc hồ sơ bằng AI

Đã triển khai trên MariaDB 11.5.2 và áp dụng riêng migration đã duyệt vào `db_job` sau khi kiểm thử trên MariaDB riêng. Database vẫn có 27 bảng. Kiểm tra trước và sau migration cho thấy số tài khoản giữ ở 10 và số hồ sơ ứng tuyển ở 2. Toàn bộ tài khoản nhận mặc định tắt và ngưỡng 50. Hai hồ sơ có sẵn đều nằm ngoài diện sàng lọc tự động.

## Migration

| Bảng | Cột | Định nghĩa | Mục đích |
| --- | --- | --- | --- |
| `users` | `ai_screening_enabled` | Boolean, NOT NULL, mặc định `false` | Công tắc của tài khoản Recruiter. |
| `users` | `ai_screening_threshold` | TINYINT UNSIGNED, NOT NULL, mặc định `50`, CHECK từ 0 đến 100 | Ngưỡng áp dụng khi Recruiter đang bật sàng lọc. |
| `applications` | `ai_screening_enrolled` | Boolean, NOT NULL, mặc định `false` | Ghi nhận đơn thuộc luồng sàng lọc tại thời điểm nộp thành công. |

Hai cột đầu là cài đặt theo tài khoản. Cột thứ ba giữ điều kiện chống áp dụng hồi tố, kể cả khi hồ sơ cũ đã có điểm đánh giá thủ công. Đơn cũ nhận mặc định `false` và giữ nguyên trạng thái khi Recruiter bật công tắc. Đơn mới chỉ nhận `true` nếu Recruiter đã bật tại thời điểm lưu. Điểm và ngưỡng thực tế tại thời điểm tự động từ chối được ghi vào ghi chú của lịch sử xử lý.

Migration `2026_11_29_120000_add_ai_screening_settings.php` thêm ba cột trên hai bảng. `application_ai_evaluations` tiếp tục dùng khóa duy nhất theo application, JobVersion, mô hình và công thức để chống trùng. Ràng buộc `users_screening_threshold_check` được xác nhận trực tiếp trên MariaDB.

## Luồng xử lý

1. Trang Tài khoản Recruiter lưu công tắc và slider 0–100 qua route cập nhật của chính tài khoản đang đăng nhập, với CSRF, kiểm tra vai trò và validation số nguyên. Nhãn phạm vi hiển thị từ 0 đến ngưỡng hiện tại.
2. `CandidateApplicationService` ghi dấu sàng lọc khi tạo đơn và lưu CV snapshot. Sau commit, đọc lại Recruiter, cài đặt và quyền sở hữu trước khi đặt đánh giá vào Queue `ai`. Dùng `AIApplicationEvaluationService` và `AIEvaluateApplicationJob` cho đúng snapshot và JobVersion. Lỗi AI được xử lý riêng để kết quả nộp hồ sơ thành công được bảo toàn.
3. Worker tự chuyển hồ sơ từ `applied` sang `rejected` nếu job được tạo theo luồng tự động, Recruiter vẫn bật tính năng, nguồn đánh giá còn hợp lệ và điểm nhỏ hơn hoặc bằng ngưỡng hiện hành. Hồ sơ đã được Recruiter xem xét hoặc có trạng thái kết thúc giữ trạng thái xử lý. Điểm thiếu, lỗi hoặc stale không kích hoạt từ chối.
4. Điểm, trạng thái và sự kiện lịch sử được ghi trong một transaction. Lịch sử ghi tài khoản Recruiter sở hữu cấu hình và nêu quyết định do AI thực hiện. Thông báo và email gửi sau commit theo nghiệp vụ từ chối hiện có. Polling cập nhật đồng thời điểm, trạng thái, nút thao tác và lịch sử mà vẫn giữ ghi chú đang nhập. Queue giữ một worker AI với timeout Evaluation 330 giây.

## File thay đổi và kiểm thử

- Migration và model `User`, `Application` lưu đúng kiểu dữ liệu. `ApplicationPolicy` dùng chung kiểm tra trạng thái đang xử lý với sàng lọc.
- `routes/recruiter.php`, `RecruiterPageController.php`, Blade tài khoản và `public/recruiter/js/ai-screening.js` cung cấp công tắc, slider và endpoint lưu.
- `CandidateApplicationService.php` ghi dấu hồ sơ mới và yêu cầu đánh giá sau commit. `AIApplicationEvaluationService.php` và `AIEvaluateApplicationJob.php` phân biệt yêu cầu tự động và thủ công. `RecruiterApplicationService.php` dùng chung luồng cập nhật trạng thái, lịch sử và thông báo. Các mảnh Blade trạng thái tải lại cùng vùng đánh giá.
- `tests/Feature/AIApplicationEvaluationTest.php` có năm ca mới về cấu hình, quyền, dispatch, ngưỡng, lỗi, retry, stale, polling và lịch sử từ chối. Hai test hồi quy ứng tuyển được chỉnh kỳ vọng gửi email trực tiếp sau commit cho khớp nghiệp vụ hiện hành.

Lệnh `php tests/Database/models.php --auth --screening` đạt **29 test, 433 assertions**. Các ca kiểm tra gồm ngưỡng 87, 88 và 89 với điểm 88, lỗi OCR, lỗi Ollama, chống trùng lịch sử và thông báo, tắt công tắc trước dispatch hoặc trước quyết định, hồ sơ đã được xem xét và phản hồi polling.

## Sử dụng và giới hạn

Vào **Nhà tuyển dụng → Cài đặt → Cài đặt hỗ trợ → Sàng lọc hồ sơ bằng AI**, bật tự động đánh giá và từ chối theo ngưỡng, chọn ngưỡng và bấm lưu. Worker `ai` dùng snapshot và JobVersion của lượt nộp. Recruiter xem điểm, kỹ năng và lịch sử quyết định ở chi tiết hồ sơ. Cần một worker AI nạp mã mới, với lệnh `php artisan queue:work ai --queue=ai --tries=3 --timeout=330 --sleep=2`.

Ngưỡng được đọc tại thời điểm worker hoàn tất. Đổi ngưỡng chỉ có hiệu lực với tác vụ tự động chưa ra quyết định. Job cũ và đánh giá thủ công lưu điểm tham khảo. Nếu tắt tính năng trong lúc xử lý, worker vẫn có thể lưu điểm, còn trạng thái hồ sơ được giữ nguyên. Nếu dịch vụ AI chưa sẵn sàng, Recruiter có thể yêu cầu đánh giá thủ công. Kiểm thử dùng phản hồi AI giả lập trên MariaDB riêng.

## Bổ sung AI Evaluation Settings

Migration `2026_11_29_130000_add_ai_evaluation_enabled_to_users.php` đã được chạy trên MariaDB riêng, sau đó áp dụng vào `db_job`. MariaDB 11.5.2 vẫn có 27 bảng. Cấu hình sàng lọc cũ và số bản ghi ứng tuyển, đánh giá AI được kiểm tra trước và sau migration.

| Cột trong `users` | Mặc định | Thay đổi |
| --- | --- | --- |
| `ai_evaluation_enabled` | Bật | Thêm `BOOLEAN NOT NULL DEFAULT TRUE`. |
| `ai_screening_enabled` | Tắt | Dùng cột hiện có. Khi tắt đánh giá, lưu công tắc sàng lọc thành `false` cùng lần cập nhật. |
| `ai_screening_threshold` | 50 | Dùng cột hiện có và CHECK ngưỡng từ 0 đến 100. Giữ ngưỡng đã chọn khi tắt công tắc. |

CHECK `users_evaluation_screening_check` yêu cầu `ai_evaluation_enabled` bằng 0 hoặc 1. Khi bằng 0, `ai_screening_enabled` cũng phải bằng 0. Các tài khoản hiện có nhận mặc định bật cho công tắc mới. Migration giữ giá trị sàng lọc và dấu `applications.ai_screening_enrolled` đã lưu.

### Luồng triển khai

- Tại **Cài đặt → Cài đặt hỗ trợ**, công tắc **AI chấm điểm hồ sơ** điều khiển việc chấm điểm. Khi tắt, giao diện vô hiệu hóa công tắc sàng lọc và backend lưu trạng thái tắt cho cả hai công tắc. Recruiter vẫn có thể lưu giá trị ngưỡng cho lần sử dụng sau.
- Khi lưu lượt ứng tuyển mới, đọc cấu hình từ Recruiter đang được khóa trong transaction. Sau commit, dùng dịch vụ và job hiện có để yêu cầu chấm điểm nếu Evaluation đã bật lúc nộp và vẫn bật lúc xếp hàng. Cột `ai_screening_enrolled` tiếp tục thể hiện hồ sơ thuộc diện tự động từ chối. Nhờ vậy bật Evaluation vẫn chấm điểm được khi Screening tắt.
- Yêu cầu thủ công kiểm tra quyền và công tắc trước khi truy vấn Ollama hoặc xếp job. Nút AI ở chi tiết hồ sơ được vô hiệu hóa khi công tắc tắt. Polling vẫn đọc được điểm và lịch sử đã hoàn tất.
- Worker kiểm tra lại công tắc trước khi đọc snapshot, gọi OCR hoặc Ollama. Tắt công tắc kết thúc các lượt `pending` và `processing` của tài khoản bằng trạng thái hiện có `failed` và mã `evaluation_disabled`, đồng thời vô hiệu hóa token đang xử lý. Giao diện hiển thị lượt đánh giá đã dừng. Kết quả `completed` và lịch sử ứng tuyển được bảo toàn. Worker kiểm tra lại token và công tắc trước khi lưu điểm hoặc từ chối. Lượt mới được tạo tự động từ lần nộp mới sau khi bật lại.
- Job đã bắt đầu trước khi tắt có thể hoàn tất lời gọi AI đang chạy. Token bị vô hiệu hóa bảo vệ database khỏi kết quả trả về muộn, kể cả khi tài khoản bật lại ngay sau đó. Candidate CV Analysis, OCR dùng riêng cho CV, Job Analysis, Recommendation và công thức Matching tiếp tục chạy theo cấu hình hiện tại.

### File và kiểm thử

File triển khai gồm migration mới, `User.php`, `RecruiterPageController.php`, ba service Applications/Evaluation hiện có, các Blade cài đặt và chi tiết đánh giá, cùng `public/recruiter/js/ai-screening.js`. Queue tiếp tục dùng `AIEvaluateApplicationJob`.

Lệnh `php tests/Database/models.php --auth --screening` đạt **31 test, 473 assertions** trên MariaDB riêng. Các ca mới kiểm tra chấm điểm tự động khi Screening tắt, tắt cả hai công tắc, chặn POST thủ công, giữ điểm hoàn tất, và vô hiệu hóa token khi tắt rồi bật lại trong lúc inference. Migration trên `db_job` được chạy sau khi các ca này đạt. Khởi động lại worker AI đang chạy để nạp kiểm tra công tắc mới.

Sau migration, lệnh `php tests/Database/models.php --auth --evaluation` đạt **50 test, 566 assertions** trên MariaDB riêng, gồm hồi quy Evaluation, Matching, Recommendation và phân tích CV.
