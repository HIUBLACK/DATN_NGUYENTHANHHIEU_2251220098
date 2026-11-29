# Giai đoạn 3.6F — OCR CV PDF dạng ảnh

Ngày kiểm tra 29/11/2026.

OCR cho CV và bản chụp CV ứng tuyển đã được cấu hình trên Windows. Máy dùng PHP CLI 8.2 với `proc_open`, Tesseract 5.4.0.20240606 có sẵn và Poppler 26.09.0. Tesseract đã nhận đủ `vie` và `eng` từ thư mục riêng của tài khoản.

## Cách xử lý

1. Worker Queue `ai` đọc PDF từ private storage, kiểm tra kích thước tối đa 5 MB và đối chiếu SHA-256. Giới hạn 10 CV mỗi ứng viên vẫn do luồng upload hiện có kiểm tra.
2. Smalot PDF Parser lấy văn bản theo trang. Trang có ít nhất 20 ký tự và 12 ký tự chữ được coi là đủ văn bản để tiếp tục. Các trang thiếu chữ mới được chuyển sang OCR trong phạm vi văn bản đầu vào của mô hình.
3. Poppler kiểm tra số trang và kích thước từng trang cần OCR bằng `pdfinfo -box`. `pdftoppm` render từng trang ở khoảng 200 DPI. Tesseract trích xuất UTF-8 với `vie+eng`. Mỗi trang đóng góp văn bản từ một nguồn. Nếu OCR không cho đủ chữ ở một trang, luồng giữ phần chữ parser lấy được trên trang đó. Tài liệu scan thiếu văn bản sử dụng được báo lỗi `ocr_no_text`.
4. Văn bản được ghép theo thứ tự trang rồi chuyển cho Qwen3 1.7B. JSON, evidence và kỹ năng tiếp tục qua bộ kiểm tra hiện tại. Kết quả OCR đi qua các trường lịch sử hiện có, với tiền tố `ocr-v1/` trong `parser_version`. Quyền sở hữu, revision và token được kiểm tra lại trước khi lưu.
5. Recruiter Evaluation dùng chung bộ đọc PDF cho CV snapshot. Khi lưu kết quả, worker xác minh lại hash của snapshot. Evaluation giữ nguồn CV và JobVersion của lượt ứng tuyển.

## Giới hạn vận hành

- Tối đa 10 trang OCR trong một PDF có tối đa 50 trang khi cần OCR. Giới hạn này áp dụng cho nhánh OCR. Mỗi ảnh tối đa 3.200 pixel mỗi cạnh, 8 triệu pixel và 10 MiB. Lệnh dùng argument array với Symfony Process. Mỗi tiến trình có tối đa 15 giây và tổng ngân sách 45 giây cho lượt OCR.
- File nguồn phụ và ảnh nằm dưới thư mục private ngẫu nhiên. Mỗi ảnh được dọn sau khi đọc và thư mục được dọn trong `finally`. Nếu tiến trình PHP bị hệ điều hành chấm dứt, quản trị viên có thể kiểm tra thư mục `resume-ocr` trong private storage để dọn thư mục mồ côi sau khi dừng worker.
- OCR báo riêng lỗi công cụ, ngôn ngữ, timeout, PDF không đọc được, ảnh hoặc số trang quá giới hạn và thiếu văn bản. Lỗi OCR kết thúc lượt hiện tại. Ứng viên có thể yêu cầu thử lại sau khi sửa PDF hoặc cấu hình. Lỗi mạng Ollama tiếp tục dùng backoff và giới hạn lượt hiện có.
- Khả năng nhận dạng phụ thuộc độ nét, chiều xoay và bố cục. Tiêu chí độ dài là phép kiểm tra lớp chữ. Một trang có lớp chữ đủ dài nhưng chứa nội dung khác ở dạng ảnh có thể bỏ sót phần ảnh. OCR giữ văn bản nhận dạng để bộ kiểm chứng evidence xử lý. Không lưu ảnh trung gian vào hồ sơ.

## Cấu hình trên Windows

1. `vie.traineddata` tải từ kho Tesseract và được đặt cùng bản sao `eng.traineddata` của Tesseract đang có. [Tesseract tessdata_fast](https://github.com/tesseract-ocr/tessdata_fast).
2. Poppler được tải bằng PowerShell từ bản phát hành ổn định `v26.09.0-0`. SHA-256 của ZIP đã khớp digest GitHub công bố. Gói được giải nén đầy đủ vào `%LOCALAPPDATA%/VIEJOB-AI/OCR` và chạy bằng đường dẫn tuyệt đối. [Bản phát hành Poppler Windows](https://github.com/oschwartz10612/poppler-windows/releases/tag/v26.09.0-0).
3. Năm biến OCR đã được cập nhật trong `.env` và cache cấu hình Laravel đã được làm mới. Các đường dẫn dưới đây là cấu hình đang dùng trên máy kiểm tra.

```dotenv
AI_CV_OCR_ENABLED=true
AI_CV_PDFINFO="C:/Users/ADMIN/AppData/Local/VIEJOB-AI/OCR/poppler-v26.09.0-0/poppler-26.09.0/Library/bin/pdfinfo.exe"
AI_CV_PDFTOPPM="C:/Users/ADMIN/AppData/Local/VIEJOB-AI/OCR/poppler-v26.09.0-0/poppler-26.09.0/Library/bin/pdftoppm.exe"
AI_CV_TESSERACT="C:/Program Files/Tesseract-OCR/tesseract.exe"
AI_CV_TESSDATA="C:/Users/ADMIN/AppData/Local/VIEJOB-AI/OCR/tessdata"
```

```powershell
$ocr = Join-Path $env:LOCALAPPDATA 'VIEJOB-AI/OCR'
$poppler = Join-Path $ocr 'poppler-v26.09.0-0/poppler-26.09.0/Library/bin'
& (Join-Path $poppler 'pdfinfo.exe') -v
& (Join-Path $poppler 'pdftoppm.exe') -v
& "C:/Program Files/Tesseract-OCR/tesseract.exe" --list-langs --tessdata-dir (Join-Path $ocr 'tessdata')
php -r "var_export(function_exists('proc_open'));"
php artisan config:clear
php artisan queue:work ai --queue=ai --tries=3 --timeout=330 --sleep=2
```

`--list-langs` cần hiện cả `vie` và `eng`. Dừng worker cũ trước khi mở worker mới. Có thể giữ thiết lập PATH hiện tại vì ứng dụng đọc đường dẫn tuyệt đối. Bản thân CV Job giữ timeout riêng 240 giây. Evaluation Job dùng 330 giây để có thời gian OCR và embedding, thấp hơn `retry_after` 360 giây.

Smoke test đầu tiên tái hiện lỗi đọc ảnh của Tesseract Windows khi đường dẫn tuyệt đối có dấu tiếng Việt. `AICvOcrService` truyền tên ảnh tương đối và giữ thư mục OCR riêng làm thư mục làm việc của tiến trình. Kiểm tra kích thước ảnh và dọn file vẫn thực hiện trên đường dẫn đầy đủ ở phía PHP.

## Kiểm thử và kiểm tra trên website

`php tests/Database/models.php --auth --evaluation` đạt **41 test, 433 assertions** trên MariaDB test riêng trong lần chạy có ca smoke tạm, gồm 40 test hồi quy và 1 ca dùng công cụ và mô hình thật. Test Recommendation đã kiểm tra nhãn điểm phần trăm hiện hành thay cho chuỗi `88.00/100` cũ. Fixture và mã smoke tạm được dọn sau khi ghi kết quả.

- **PDF scan song ngữ**. Symfony Process chạy Poppler và Tesseract thật trong 1,10 giây. Văn bản đầu ra chứa đúng câu tiếng Việt có dấu và câu kỹ năng tiếng Anh.
- **PDF hỗn hợp**. OCR hoàn thành trong 1,28 giây. Văn bản từ trang có chữ đứng trước trang scan và đoạn nhận dạng chỉ xuất hiện một lần.
- **CV OCR và Qwen3 1.7B**. Service lưu revision ở trạng thái `completed` trong 7,33 giây, ghi tiền tố `ocr-v1/` và mã kỹ năng PHP có bằng chứng. Thư mục OCR tạm đã được dọn.
- **Recruiter Evaluation**. Service đọc PDF snapshot còn thiếu phân tích revision, gọi Qwen3 1.7B và EmbeddingGemma 300M thật. Kết quả lưu sau 13,40 giây với Semantic 61,50, Skill 100,00 và tổng 76,90. Đánh giá trỏ đúng JobVersion fixture. SHA-256 của snapshot giữ nguyên và phân tích CV lịch sử chưa bị ghi đè.

Smoke test chạy trực tiếp các service mà worker sử dụng, với PDF giả lập và dữ liệu tuyển dụng trên MariaDB riêng. Để lặp lại qua website, chạy worker với cấu hình mới, tải PDF scan ở trang quản lý CV và kiểm tra trạng thái hoàn tất cùng tiền tố `ocr-v1/`. Recruiter có thể đánh giá một hồ sơ thử đã nộp bằng PDF scan để đối chiếu kết quả với snapshot.

Các file chính gồm `AICvOcrService.php`, `AIResumeAnalysisService.php`, `AIApplicationEvaluationService.php`, `AIEvaluateApplicationJob.php`, `config/ai.php`, `.env.example`, Blade thông báo lỗi CV và các fixture/test OCR. Cơ sở dữ liệu tiếp tục dùng 27 bảng và metadata revision hiện có.
