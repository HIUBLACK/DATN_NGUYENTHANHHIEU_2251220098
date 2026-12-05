# Kiểm thử xử lý lỗi AI

Lệnh: `php tests/Database/models.php --auth --ai-experiment-regression`. Kết quả thật: **62 đạt, 1 skip có chủ đích, 0 lỗi/thất bại, 593 assertions**, 38,232 giây. [JUnit đầy đủ](regression-tests.xml). Smoke Job cũ bị skip vì không bật flag riêng; corpus thật 40 tài liệu đã chạy riêng, không tính skip thành đạt.

Đây là kiểm thử phần mềm với mock lỗi HTTP/OCR và MariaDB riêng, **không phải đánh giá độ chính xác AI**. Không tắt Ollama thật để gây gián đoạn người dùng. Dữ liệu/fixture cụ thể nằm trong các phương thức test được ghi dưới đây.

| Tình huống/đầu vào | Mong đợi | Thực tế | Minh chứng | Kết quả |
| --- | --- | --- | --- | --- |
| JSON thiếu/sai section, trường lệnh ngoài schema | Chặn lưu JSON không hợp lệ | Bị từ chối, không ghi kết quả giả | AIJobAnalysisTest::test_invalid_output_cannot_write_results_or_obey_document_commands | Pass |
| Claim Docker/Kubernetes không có trong nguồn | Loại claim sai, không mở rộng kỹ năng | Giữ claim có bằng chứng, đếm claim loại | ResumeAnalysisTest::test_retry_is_owner_only_and_untrusted_output_is_rejected; AIExtractionQualityTest::test_injected_instructions_do_not_bypass_evidence_validation | Pass |
| Model trả rỗng dù Job có nội dung | Không coi completed là hợp lệ | empty_job_extraction | AIJobAnalysisTest::test_empty_model_result_with_substantive_text_is_not_fake_success | Pass |
| Học vấn/IELTS trong experience/preferred skills | Chuyển fact đã kiểm chứng về học vấn/chứng chỉ | Nhóm được sửa, quyền lợi bị bỏ | AIExtractionQualityTest::test_verified_education_is_reclassified_and_benefits_excluded | Pass |
| PDF scan/hỗn hợp giả lập, OCR mocked | Đúng thứ tự trang, không nhân đôi | Pipeline tới AI theo trang | ResumeAnalysisTest::test_scan_and_mixed_pdf_reach_ai_in_page_order | Pass |
| PDF không đọc được/không có chữ | Không gọi model để bịa kết quả | Trả trạng thái lỗi | ResumeAnalysisTest::test_unreadable_pdf_fails_queue_without_calling_ollama | Pass |
| Thiếu OCR tool, vượt giới hạn, OCR timeout | Mã lỗi rõ, không rò file tạm/retry vô hạn | Giới hạn và cleanup được kiểm chứng | ResumeAnalysisTest::test_ocr_limits_and_timeout_stop_without_leaking_temporary_files | Pass |
| Kết nối Ollama timeout giả lập | Retry hữu hạn, token cũ không ghi sai | Lỗi/khôi phục đúng revision | AIJobAnalysisTest::test_timeout_has_bounded_retries_and_stale_token_cannot_fail_new_attempt; ResumeAnalysisTest::test_temporary_failure_recovers_and_saves_the_same_revision | Pass |
| done_reason=length cho CV và Job | Không chấp nhận đầu ra bị cắt | ollama_output_truncated | AIExtractionQualityTest::test_truncated_cv_and_job_outputs_are_never_accepted | Pass |
| Thiếu đầu vào embedding hoặc lỗi vector | Không tạo total giả | unavailable/insufficient_data; không hoàn thành | AIMatchingTest::test_semantic_unavailable_or_missing_input_never_completes | Pass |
| CV chính/revision/JobVersion đổi khi xử lý | Không phục vụ điểm cũ | Fingerprint/stale chặn | AIMatchingTest::test_versions_primary_cv_and_revision_invalidate_old_results; test_semantic_rechecks_inputs_and_permission_after_http | Pass |
| Một tin thiếu dữ liệu trong Recommendation | Không phá toàn bộ run hợp lệ | Tin không đủ bị bỏ qua | AIRecommendationTest::test_empty_job_embedding_is_skipped_without_failing_other_recommendations | Pass |

Lỗi nhận diện thiếu kỹ năng trong thế giới thực không thể được chứng minh đã giải quyết bằng các test trên. [Quan sát CV01/JOB01](extraction-case-review.md) cho thấy model vẫn bỏ nhiệm vụ/role. Không có nhãn duyệt nên chưa tính FN/F1 chính thức. Các scan thật trong corpus đều rõ, chưa chạy phép đo chất lượng riêng trên scan mờ/xoay/nhiễu; không tuyên bố OCR xử lý tốt mọi chất lượng.

Regression có test nghiệp vụ Screening hiện hành trên dữ liệu fixture riêng, không xử lý hồ sơ production. **Lượt đo corpus** tắt Screening và fake Queue hoàn toàn. Không thay chức năng tự từ chối đang có trong production; điểm thấp do thiếu bằng chứng vẫn là rủi ro phải mô tả trong báo cáo đồ án.
