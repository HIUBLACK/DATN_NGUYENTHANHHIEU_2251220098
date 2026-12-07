# Minh chứng kỹ thuật

Prompt và JSON Schema thực tế được lấy bằng Reflection từ AIOllamaService, lưu ở outputs/cv-prompt.json, cv-schema.json, job-prompt.json, job-schema.json. Các file *-raw-*.json là phản hồi Qwen thật của dữ liệu giả lập, có metadata thời gian và nội dung JSON trước validator. cv-extraction-results.json và job-extraction-results.json là kết quả đã lưu, không chỉnh sửa để tăng độ chính xác.

## Luồng và trách nhiệm

1. RecruiterJobService.saveForReview → JobModerationService.decide → AIJobAnalysisService.afterApproval → AIAnalyzeJobJob.
2. CandidateResumeService.upload → resume revision private → AIResumeAnalysisService.enqueue → AIAnalyzeResumeJob.
3. AIResumeAnalysisService.readPrivatePdf ưu tiên smalot/pdfparser; trang thiếu chữ chuyển AICvOcrService/Poppler/Tesseract, ghép theo thứ tự. Qwen chỉ nhận văn bản sau trích xuất.
4. AIOllamaService dùng structured output, kiểm tra schema, giới hạn token và evidence nguyên văn. Sai claim bị loại; toàn bộ claim sai gây unsupported_ai_claim.
5. AIJobSkillService.resolve chuẩn hóa tên/alias bằng JobCatalog, khớp biên từ; bổ sung catalog_evidence trong yêu cầu, lưu supplemented_skill_ids. Không suy đoán kỹ năng từ mô tả nhiệm vụ. Chính sách hiện hành gộp kỹ năng ưu tiên trong yêu cầu.
6. AIMatchingService.forCandidate kiểm tra CV chính, revision, published version, quyền và fingerprint trước/sau embedding. JSON kỹ năng phải khớp pivot.
7. AISemanticSimilarityService.prepareText bỏ thông tin cá nhân, chuẩn hóa và loại trùng; compare dùng /api/embed thật, kiểm tra vector hữu hạn, kích thước và norm. Cache gắn identity/revision/version, digest model, cấu hình và đoạn văn bản.
8. AIRecommendationService và AIApplicationEvaluationService tái sử dụng Matching. Evaluation dùng CV snapshot và JobVersion lúc nộp, không lấy tùy ý CV mới.

## Công thức

Cosine = dot(u,v)/(norm(u)×norm(v)). Semantic = 100×clamp(cosine,0,1). Các đoạn được chuẩn hóa và gộp theo logic meanVector hiện hành; không viết lại trong script đo.

Skill = 100×số mã kỹ năng đáp ứng/số mã kỹ năng yêu cầu hợp lệ, sau loại trùng. v2-required = round(0.6×Semantic+0.4×Skill,2). v2-semantic-only = round(Semantic,2), Skill NULL. Insufficient hoặc embedding không hợp lệ không được tạo điểm.

Qwen3 và EmbeddingGemma là mô hình có sẵn. Pipeline PDF/OCR, evidence validation, danh mục/alias, quản lý revision/snapshot, công thức kết hợp, cache/fingerprint, quyền và Queue là phần tích hợp/thuật toán nghiệp vụ của dự án. Completed không chứng minh trích xuất đầy đủ hoặc tuyển dụng chính xác.

## Retry và Screening

Queue ai có retry_after 360 giây, worker timeout 330, tối đa 3 lần; log có token hash, attempt, version và trạng thái để đối chiếu. Không thay token hoặc retry toàn bộ queue production.

Screening tắt trong tập đo live. Source hiện tại có tự động từ chối ở/bên dưới ngưỡng trong trường hợp đủ điều kiện; kiểm thử hồi quy đối chiếu đúng source, không sửa sang quy tắc khác. Những tình huống ngưỡng, thiếu điểm, stale, quyền được ghi riêng là test với AI mock, không phải đánh giá chất lượng AI thật.
