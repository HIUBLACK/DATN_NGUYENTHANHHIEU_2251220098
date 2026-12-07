# Phương pháp thực nghiệm v2

## Phạm vi và phiên bản

Đo source hiện hành ngày 05/12/2026: requirements-2.3, coverage-1, career-4, v2-required và v2-semantic-only. Yêu cầu đầu vào nhắc requirements-2.2; không hoàn nguyên thay đổi 2.3 vừa được duyệt. JOB13 có thể chuyển sang semantic-only nếu claim ngoài danh mục có bằng chứng hợp lệ. Không mặc định JOB13 phải insufficient.

12 PDF và 13 tin lấy nguyên bản từ docs/ai-test-dataset. Không dùng bản ghi db_job. Nội dung mô tả, yêu cầu, quyền lợi giữ nguyên. Các trường danh mục được ánh xạ trong dataset-manifest.json. Địa chỉ thử nghiệm là 01 Đường thực nghiệm, tỉnh 48 và xã hợp lệ đầu tiên của tỉnh; hạn nộp là ngày chạy cộng 60 ngày, số lượng 1, onsite/full_time. Các điều chỉnh này không phải Ground Truth chuyên môn.

## Cô lập

Runner tạo MariaDB viejob_models_test_<12 ký tự hex>, migrate trên kết nối test và kiểm tra schema với production bằng truy vấn chỉ đọc. Storage private, cache embedding file, session array, mail array, queue database và log tách biệt. Hook kiểm tra database trước truy vấn của luồng thực nghiệm. Hai Candidate chứa lần lượt 10 và 2 CV, tuân thủ giới hạn upload. Không dừng hoặc xử lý queue production. Một worker thử nghiệm chạy tuần tự trong tiến trình bằng Artisan queue:work ai; worker dùng timeout 330, tries 3.

Không có Playwright trong môi trường hiện tại. Luồng tạo/gửi duyệt, phê duyệt, upload, ứng tuyển là **service integration**, worker/database/Ollama thật. Bộ hồi quy có HTTP feature tests, mock AI cho tình huống lỗi. Không gọi đây là E2E trình duyệt. Tài khoản được tạo qua fixture; đây không phải kiểm thử giao diện đăng ký.

## Xếp hạng

- Keyword baseline: chuẩn hóa chữ thường Unicode; tách token bằng ký tự ngoài chữ/số/+/#/dấu chấm. Truy vấn gồm tiêu đề, mô tả và yêu cầu Job; tài liệu là văn bản PDF Parser/OCR CV. Điểm là tỷ lệ token truy vấn duy nhất xuất hiện trong CV ×100. Không dùng kỹ năng do AI để tạo baseline.
- Sáu phương pháp chỉ so sánh trên cùng tập cặp completed có cả Semantic và Skill khác NULL. Các tổ hợp 50/50, 60/40, 40/60 chỉ tính ngoại tuyến; không đổi production.
- Thuật toán hiện hành có semantic-only được xuất riêng với pool all_completed. Hòa điểm sắp theo mã Job tăng dần. NULL không chuyển thành 0; cặp thất bại vẫn có dòng trong matching-results.csv.
- Chưa có nhãn xác nhận: không tính hoặc công bố Precision/Recall/F1/P@5/R@5/NDCG@5. Bảng review để trống nhãn và tách khỏi điểm hệ thống.

## Thời gian và khả năng tái lập

performance-results.csv là wall-clock từng lời gọi; `returned` chỉ có nghĩa hàm trả về, phải đối chiếu trạng thái DB để kết luận nghiệp vụ. Queue drain có thể chứa retry của tài liệu trước đó; không xem nó là thời gian suy luận riêng của tài liệu đang ghi tên. inference-results.csv lấy thời gian load/prompt/generation do Ollama trả về. P95 nearest-rank chỉ xuất khi nhóm có ít nhất 20 mẫu. Không suy diễn thời gian chờ queue từ thời gian suy luận.

resource-samples.csv lấy tài nguyên PHP/Ollama liên quan trên máy, có thể chứa tiến trình website; không khẳng định là chi phí riêng thực nghiệm. WMI bị từ chối nên một số thông số phần cứng chưa thu được. Kiểm tra model digest trong environment-runtime.json; source-hashes.json ghi hash file vì working tree có thay đổi chưa commit.

Chạy lại có chủ đích: `php tests/Database/models.php --auth --ai-v2`; hồi quy: `php tests/Database/models.php --auth --ai-v2-regression`; tổng hợp: `php tests/Support/summarize-ai-experiments-v2.php`. Sao chép thư mục kết quả trước khi đo lại để giữ bằng chứng lần trước. Runner xóa database test khi kết thúc, không để tài khoản test trong website chính.
