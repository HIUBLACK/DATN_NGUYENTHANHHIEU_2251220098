# Phương án kỹ năng bắt buộc và điểm ngữ nghĩa

Ngày khảo sát: 05/12/2026. Trạng thái: đã được duyệt, đã triển khai code và áp dụng migration ngày 05/12/2026. Kết quả chi tiết: `backend-ai-required-skills-implementation.md`.

## Kết quả khảo sát

- `AIJobAnalysisService` đang ưu tiên kỹ năng Recruiter chọn; chưa đồng bộ kỹ năng AI vào `job_version_skills`.
- `AIMatchingService` đang cho điểm kỹ năng 0 khi danh sách bắt buộc rỗng và luôn dùng công thức 60/40.
- Database thực tế: `recommendation_items.skill_score` là DECIMAL(5,2) NOT NULL.
- `application_ai_evaluations.skill_score` cho phép NULL, nhưng CHECK `ai_check_2` bắt buộc có điểm kỹ năng khi completed.

## Migration tối thiểu đề xuất

1. Cho phép NULL ở `recommendation_items.skill_score`; không đổi kiểu DECIMAL(5,2).
2. Evaluation dùng CHECK chấp nhận ngữ nghĩa thuần khi phiên bản là `v2-semantic-only`, skill_score NULL, score bằng semantic_score và matched/missing là mảng rỗng. Recommendation item không có cột phiên bản; CHECK kiểm tra các bất biến điểm/mảng, Service kiểm tra phương pháp, phiên bản run và nguồn dữ liệu. Không thêm cột/bảng. Vẫn yêu cầu đủ trường hoàn thành hiện có.
3. Với công thức có kỹ năng (kể cả lịch sử v1), vẫn yêu cầu skill_score trong khoảng 0–100. Kết quả mới dùng `v2-required`.
4. Không thêm bảng, không backfill, không sửa điểm lịch sử. Không rollback về NOT NULL nếu đã có kết quả ngữ nghĩa thuần; phải chặn rollback có nguy cơ mất dữ liệu.

## Thay đổi code sau khi duyệt

- Bỏ chọn kỹ năng khỏi form, validation bắt buộc và bản xem trước; không nhận danh sách thủ công từ request mới.
- AI trích xuất kỹ năng có bằng chứng; đối chiếu chính xác tên hoặc alias trong JobCatalog, không dùng substring để nhận nhầm Java/JavaScript.
- Loại kỹ năng ưu tiên/không bắt buộc; lưu metadata phân biệt danh sách rỗng hợp lệ, dữ liệu bị loại và phân tích thiếu.
- Đồng bộ kỹ năng bắt buộc hợp lệ vào đúng JobVersion trong transaction với kiểm tra token; giữ lịch sử và không phân tích lại hàng loạt.
- Chỉ áp dụng semantic-only khi dữ liệu xác nhận không có yêu cầu kỹ năng bắt buộc. Lỗi AI, bằng chứng bị loại hoặc toàn bộ kỹ năng bắt buộc ngoài danh mục không được chuyển thành danh sách rỗng hợp lệ.
- Recommendation và Evaluation dùng chung quyết định phương pháp tính điểm, fingerprint và phiên bản công thức; giao diện thể hiện N/A và phương pháp thực tế.
- Giữ cơ chế kiểm duyệt, Queue, polling và Screening hiện có.

## Kiểm thử dự kiến

- Trích xuất bắt buộc/ưu tiên, alias, kỹ năng ngoài danh mục và bằng chứng không hợp lệ.
- Có kỹ năng: 60/40; rỗng hợp lệ: semantic-only; thiếu dữ liệu: không hoàn thành giả.
- Lưu Recommendation/Evaluation và kiểm tra CHECK trên MariaDB test riêng.
- Hồi quy gửi duyệt, token, phiên bản và tương thích kết quả cũ; không reset/seed database chính.
