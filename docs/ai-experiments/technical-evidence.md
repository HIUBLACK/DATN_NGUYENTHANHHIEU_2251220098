# Minh chứng kỹ thuật từ source đang chạy

## Prompt và JSON Schema thật

Prompt/schema được đọc trực tiếp bằng Reflection từ `AIOllamaService::prompt()` và `schema()` trong lượt chạy, không chép lại từ tài liệu cũ:

- [Prompt CV](outputs/cv-prompt.json), [Schema CV](outputs/cv-schema.json).
- [Prompt Job](outputs/job-prompt.json), [Schema Job](outputs/job-schema.json).
- Mỗi tài liệu có `outputs/CVxx-ollama-response.json` hoặc `JOBxx-ollama-response.json` là phản hồi HTTP thật (gồm content JSON và timing); `*-validated.json` là sau evidence validation. JSON null nghĩa xử lý thất bại, không tạo mẫu thay thế.

Ví dụ: [CV01 đã kiểm chứng](outputs/CV01-validated.json), [Job01 đã kiểm chứng](outputs/JOB01-validated.json). Chỉ dùng dữ liệu giả lập nên không chứa CV production/credential. Xem raw response để nhận biết model trả claim nào nhưng hệ thống không chấp nhận.

## Pipeline và trách nhiệm

1. `CandidateResumeService` quản lý upload, revision, private PDF, CV chính; `AIAnalyzeResumeJob` gọi `AIResumeAnalysisService::process()` sau commit.
2. `verifiedPrivatePdf()` kiểm tra đường dẫn private, giới hạn 5MB, SHA-256. `readPrivatePdf()` dùng smalot/pdfparser, theo trang; trang không đủ chữ gọi `AICvOcrService::readPages()`. Poppler render 200 DPI, Tesseract vie+eng. Tối đa 10 trang OCR, tối đa 50 trang tài liệu, deadline OCR 45 giây; file tạm dọn finally. Snapshot cũng dùng cùng service.
3. `AIOllamaService::analyze()` / `analyzeJob()` dùng Ollama /api/chat, Qwen3 1.7B, temperature=0, think=false, schema có cấu trúc. Prompt đặt system, tài liệu đặt user dưới dạng dữ liệu không tin cậy. `done_reason=length` là lỗi, không completed giả.
4. `validate()` yêu cầu text nằm trong evidence, evidence nằm trong nguồn sau normalize; sai bằng chứng bị loại, tất cả claim bị loại thì lỗi unsupported_ai_claim. Không dịch/đoán dữ kiện. Job còn `classifyJobClaims()` tách học vấn/chứng chỉ/quyền lợi. rejected_claim_count=0 không chứng minh đầy đủ.
5. `JobCatalog::skillsInVerifiedClaims()` đối chiếu tên danh mục trong claim CV đã kiểm chứng, dùng biên Unicode để không nhận Git từ GitHub, Java từ JavaScript. `AIJobAnalysisService::normalizeSkills()` ưu tiên kỹ năng có cấu trúc Recruiter chọn; không tự thay pivot Job.
6. `AIMatchingService::embeddingTexts()` chuẩn hóa danh sách kỹ năng từ cùng JobCatalog cho Candidate và Recruiter. `AISemanticSimilarityService::prepareText()` chỉ lấy nhóm nghề nghiệp cho phép, bỏ thông tin cá nhân/học vấn/quyền lợi, loại trùng. CV thêm summary; Job thêm kinh nghiệm và position/specialization/level.
7. EmbeddingGemma qua /api/embed, truncate=false; kiểm tra số vector, số chiều, số hữu hạn, norm khác 0, model digest. Đoạn 1.000 ký tự, tổng đầu vào 6.000; quá dài báo lỗi. Vector đoạn chuẩn hóa rồi cộng theo trọng số độ dài và chuẩn hóa lại.
8. `AIRecommendationService` quản lý run/item, token, fingerprint, tối đa 20 tin, bỏ tin không hợp lệ theo chính sách; `AIApplicationEvaluationService` đánh giá snapshot/JobVersion lịch sử, bảo toàn revision và kiểm tra quyền.

## Công thức thực tế

Với vector không bằng 0: cosine = `(u·v)/(||u||₂ ||v||₂)`. Normalize L2 trước tích vô hướng, clamp cosine vào [-1,1]. Semantic=100×clamp(cosine,0,1).

Skill=100×số ID kỹ năng bắt buộc có trong CV/số ID bắt buộc duy nhất. Không có bắt buộc thì Skill=0 theo v1 hiện tại; không dùng semantic-only 3.6J. Matching=round(0.6×Semantic+0.4×Skill,2). Thiếu điểm thành phần thì total=NULL, không tạo điểm giả. 50/50 và 40/60 chỉ xuất ở script thực nghiệm, không đổi production.

## Queue, retry, cache, lỗi

`AIAnalyzeResumeJob`, `AIAnalyzeJobJob`, `AIRecommendJobsJob`, `AIEvaluateApplicationJob`: xem source thực tế trong app/Jobs. CV và Recommendation có tries=3, timeout=240, backoff=[30,90], queue/connection ai sau commit. Khóa chung ollama-cv-single-worker TTL 300 để hạn chế tranh GPU; bận release 30. Timeout worker vận hành cần phù hợp Job hiện hành, không suy ra mọi Job là 330 chỉ từ tài liệu cũ.

Service kiểm tra processing token, lease, attempt_count, revision/JobVersion và quyền trước ghi; terminal/obsolete không được ghi đè hiện hành. Lỗi JSON, evidence, HTTP, OCR và dữ liệu đầu vào có mã riêng. Cache semantic có digest, preprocessing/config, nội dung chunks và identity; TTL mặc định 3.600 giây, lock 120 giây, block 2 giây. career-4 tách cache cũ. Fingerprint kiểm tra lại khi đổi CV chính/revision/published version/trạng thái công khai.

Các test regression kiểm chứng các cơ chế này; lượt đo tốc độ gọi Service trực tiếp nên không đo queue waiting hoặc thao tác cập nhật database recommendation end-to-end.

## Mô hình sẵn có và phần dự án xây dựng

Qwen3 1.7B và EmbeddingGemma 300M là mô hình có sẵn, chạy inference qua Ollama; dự án không tự huấn luyện/fine-tune chúng. smalot, Poppler và Tesseract là công cụ có sẵn. Dự án xây prompt/schema, validation/evidence, chuẩn hóa JobCatalog, xử lý PDF/OCR fallback an toàn, chuẩn bị văn bản, kiểm tra/tổng hợp vector, cosine/skill/weighted score, version/cache/queue, phân quyền và nghiệp vụ tuyển dụng. Không trình bày mô hình nền như thuật toán do sinh viên tự phát minh.
