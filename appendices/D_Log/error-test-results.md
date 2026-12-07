# Kiểm thử lỗi và giới hạn

## Lỗi thật trong tập dữ liệu

| Mẫu | Kết quả | Bằng chứng và nhận xét |
|---|---|---|
| JOB07 | FAIL sau 3 lần, unsupported_ai_claim | Qwen dịch `text` sang tiếng Anh trong khi `evidence` tiếng Việt. Ví dụ `Use Python` không nằm nguyên văn trong `Sử dụng Python, SQL, Excel và Power BI.`. Validator loại toàn bộ claim. Xem outputs/JOB07-raw-7.json và log version 7. |
| JOB09 | FAIL sau 3 lần, unsupported_ai_claim | Bước evidence thất bại; xem phản hồi thô và log version 9. Không sửa kết quả hoặc coi DONE là completed. |
| JOB11 | AI completed nhưng skill_resolution=insufficient | Qwen phân loại câu nghiệp vụ/không yêu cầu kỹ năng vào danh sách kỹ năng. Có claim từ mô tả nằm ngoài mục yêu cầu; resolver giữ chặn khi danh sách hợp lệ rỗng và bằng chứng không thuộc yêu cầu. Không tự chuyển sang semantic-only để ép đạt mục tiêu mẫu. |
| JOB13 | PASS semantic-only | Kỹ năng ngoài danh mục có bằng chứng; chính sách 2.3 trả none/outside_catalog. Không còn dùng kỳ vọng insufficient của 2.2. |
| CV06/CV10/CV11 | PASS pipeline | OCR thật trên hai scan và trang 2 của mixed; kết quả phân tích lưu đúng revision. Không đồng nghĩa nội dung OCR hoàn hảo. |

Các claim bị bỏ sót, bổ sung catalog_evidence, rejected_claim_count và unmapped_claims được giữ trong JSON. Phản hồi raw có thể chứa phân loại sai dù validator chấp nhận trích dẫn; cần người đánh giá kiểm tra Ground Truth.

## Regression phần mềm, AI/process được mock

JUnit regression-tests.xml: **86 test đạt, 1 bỏ qua, 0 thất bại; 870 assertions**. Test bị bỏ qua là `test_synthetic_job_corpus_with_real_ollama`, bộ opt-in khác; lần chạy live hiện tại đã có log riêng.

| Trường hợp | Kỳ vọng | Kết quả |
|---|---|---|
| Timeout/kết nối Ollama, retry phục hồi | Giới hạn lượt thử, kết quả lưu đúng revision/token | PASS: timeout_has_bounded_retries, temporary_failure_recovers |
| JSON lỗi/bị cắt, claim không có bằng chứng | Chặn lưu thông tin sai, không tạo điểm giả | PASS: truncated_json, injected_instructions, only_evidence_verified_claims |
| PDF hỏng, OCR timeout/quá giới hạn | Không gọi AI sai, dọn file tạm | PASS: unreadable_pdf, ocr_limits_and_timeout |
| CV/revision/JobVersion thay đổi | Kết quả cũ bị loại | PASS: versions_primary_cv_and_revision, semantic_rechecks_inputs, snapshot_fallback |
| Alias/biên từ/bỏ sót | Loại trùng, không lấy Git từ GitHub, bổ sung có nguồn | PASS: catalog_fallback_keeps_source_evidence_aliases_boundaries_and_unique_ids |
| Screening dưới/bằng/trên ngưỡng | Đúng quy tắc source hiện hành | PASS: screening_rejects_automatically_at_or_below_current_threshold |
| Screening tắt, lỗi, NULL/stale, OCR lỗi | Không từ chối nhầm, không backfill | PASS: screening_preserves_historical_disabled_stale, screening_ai_or_ocr_failure |
| Quyền sở hữu và trạng thái công khai | Không đọc/xử lý dữ liệu ngoài quyền | PASS: ownership_role_active_and_public_visibility và only_owner_can_request |

Không dừng Ollama thật của người dùng để mô phỏng mất dịch vụ. Các test lỗi là mô phỏng có kiểm soát, không phải đo chất lượng Qwen. Tính bất biến sau thay revision/version được kiểm tra bằng regression; live chỉ đối chiếu hash snapshot tại thời điểm nộp và kết quả Matching/Evaluation cùng nguồn.

## Hạn chế công cụ đo

- `queue:work --stop-when-empty` có thể trả về trong lúc job đang delayed. JOB07/JOB09 ở bảng quan sát ban đầu là pending, sau đó retry khi drain tiếp theo. `outputs/job-terminal-snapshot.json` đã đọc lại DB test; file kết quả chính dùng trạng thái terminal. Không gọi pending là thành công.
- Tên file raw ghi sample đang drain, không nhất thiết là tài liệu của job retry. Đối chiếu thời gian `created_at` và log queue/version; không dùng tên file một mình để gán nhãn. raw-evidence-diagnostics.json là đối chiếu chuỗi hỗ trợ, không phải Ground Truth.
- Một nhãn chi tiết `no run` ở dòng recommendation PASS là lỗi thông báo của script phiên bản đầu (error_code NULL bị fallback). JSON run thực tế đều được lưu để kiểm tra; helper đã sửa cho lượt sau. Giữ CSV gốc làm bằng chứng.
- Chưa kiểm thử trình duyệt, đăng nhập qua UI, animation/polling trực quan hoặc chụp ảnh. Không tuyên bố E2E trình duyệt hoàn thành.
