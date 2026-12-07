# Chạy lại JOB07, JOB09, JOB11

Ngày 05/12/2026; Qwen thật, source requirements-2.3 giữ nguyên. Database riêng viejob_models_test_b8107f990983, dữ liệu lấy từ ba file trong docs/ai-test-dataset. Không chạy lại CV, Matching hoặc production.

| Mẫu | Trạng thái cuối | Lượt xử lý | Kết luận |
|---|---|---:|---|
| JOB07 | failed / unsupported_ai_claim | 3 | Lỗi bằng chứng vẫn tái hiện |
| JOB09 | failed / unsupported_ai_claim | 3 | Lỗi bằng chứng vẫn tái hiện |
| JOB11 | completed / skill_resolution insufficient | 1 | Phân tích có kết quả nhưng danh sách kỹ năng chưa đủ điều kiện tính điểm |

Kết quả giống lần thực nghiệm trước; chưa sửa chức năng để ép thành công. Tổng lượt chạy 2 phút 47,097 giây, 52 MB peak PHP. Runner đạt 1 test/2 assertions chỉ xác minh cô lập database và đủ ba bản ghi, không có nghĩa ba tin phân tích thành công.

Đã chờ retry theo backoff thật và đọc trạng thái terminal từ DB trước khi dọn database test. Bằng chứng: job-extraction-results.json, logs/laravel.log, logs/worker.txt, logs/run.txt và recheck-tests.xml. File raw ghi nhãn sample vòng lặp hiện hành; các file mang tiền tố JOB13 là phản hồi retry của JOB07/JOB09, không có tin JOB13 được tạo trong lượt này. Dùng job_version_id trong log để xác định: 1=JOB07, 2=JOB09, 3=JOB11.

Không sửa source nghiệp vụ, không cập nhật db_job; runner xác nhận schema/migration history chính giữ nguyên. Kết quả ban đầu trong thư mục cha được bảo toàn.
