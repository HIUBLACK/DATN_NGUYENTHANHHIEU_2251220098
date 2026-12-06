# Sửa lỗi JOB07, JOB09 và JOB11 — requirements-2.4

Ngày 05/12/2026. Đây là kiểm chứng sau sửa, không thay thế kết quả thực nghiệm requirements-2.3 trong experiment-report.md.

## Thay đổi

- Prompt Job nhấn mạnh giữ nguyên ngôn ngữ, đưa ví dụ trích xuất Python từ câu tiếng Việt; yêu cầu chung và câu không yêu cầu kỹ năng không thuộc danh sách kỹ năng kỹ thuật. Prompt CV giữ nguyên.
- Khi model diễn giải tên kỹ năng sai, chỉ dùng lại evidence nếu evidence có thật trong nguồn, dài tối đa 160 ký tự và khớp tên/alias danh mục. Bản dịch của model bị bỏ; resolver vẫn kiểm tra evidence thuộc mục yêu cầu. Trích dẫn giả không được cứu.
- Tin nói rõ không yêu cầu kỹ năng công nghệ/kỹ thuật được xác minh từ nguồn. Chỉ chấp nhận khi không có kỹ năng danh mục và các câu còn lại thuộc nhóm yêu cầu chung được nhận diện hạn chế. Câu kỹ thuật ngoài danh mục hoặc điều kiện mâu thuẫn chưa giải thích vẫn chặn suy luận rỗng.
- Bump job_skill_policy và resolver_version thành requirements-2.4 để đổi fingerprint. Không đổi công thức điểm, schema, model hoặc dữ liệu production; không backfill kết quả cũ.

File: app/Services/AIOllamaService.php, app/Services/AIJobSkillService.php, config/ai.php, tests/Feature/AIRequiredSkillsTest.php. Runner test bổ sung đường dẫn JUnit riêng cho recheck để không ghi đè bằng chứng thực nghiệm cũ.

## Kiểm thử

Test trọng tâm MariaDB riêng: **15/15 đạt, 102 assertions**. Kiểm tra cứu claim dịch sai bằng evidence danh mục, chặn trích dẫn giả, xử lý phủ định rõ ràng, yêu cầu mâu thuẫn, kỹ năng ngoài danh mục, công thức và pivot. Kiểm tra cú pháp hai Service đạt.

Ba lượt Qwen3 thật độc lập, mỗi lượt tạo database test riêng và cùng ba fixture:

| Tin | Lượt 1 | Lượt 2 | Lượt 3 | Kỹ năng/kết quả |
|---|---|---|---|---|
| JOB07 | completed, attempt 1 | completed, attempt 1 | completed, attempt 1 | required: Excel, Power BI, Python, SQL |
| JOB09 | completed, attempt 1 | completed, attempt 1 | completed, attempt 1 | required: Git, Postman, SQL, Selenium |
| JOB11 | completed, attempt 1 | completed, attempt 1 | completed, attempt 1 | none: không yêu cầu kỹ năng, đủ điều kiện semantic-only |

Bằng chứng DB, raw Qwen, log và cấu hình: recheck-20261205-052830/, recheck-20261205-052910/, recheck-20261205-052951/. **9/9 kết quả đã lưu completed**, không chỉ quan sát Queue DONE. Bộ này không chạy lại 156 cặp, không đo lại điểm embedding; không tuyên bố các điểm cũ đã được cập nhật.

## Giới hạn và vận hành

Ba mẫu/ba lượt không chứng minh độ chính xác tổng quát. Bộ nhận diện yêu cầu chung cố ý hẹp: cách diễn đạt khác có thể vẫn insufficient, tránh tự kết luận không có kỹ năng khi nguồn mơ hồ. Evidence thuộc mô tả không được chốt làm kỹ năng yêu cầu. CV validator, JSON validation, quyền và token/revision giữ nguyên.

Dừng worker AI cũ bằng Ctrl+C rồi chạy lại `php artisan queue:work ai --queue=ai --tries=3 --timeout=330 --sleep=2` để nạp code. Không chạy thêm worker thứ hai. Các tin đã failed hoặc insufficient trong db_job không tự thay đổi; chưa thực hiện retry hoặc chỉnh dữ liệu các tin đó trong lần sửa này.
