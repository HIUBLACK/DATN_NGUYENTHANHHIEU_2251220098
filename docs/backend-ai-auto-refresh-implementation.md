# Giai đoạn 3.6F.1 — Tự cập nhật trạng thái AI

Candidate và Recruiter nhận kết quả khi worker hoàn tất. JavaScript chỉ cập nhật vùng AI trên trang. Các form tải CV, bộ lọc danh sách, ghi chú Recruiter và thao tác xử lý hồ sơ nằm ngoài vùng thay thế.

| Màn hình | Endpoint chỉ đọc | Nguồn kiểm tra |
| --- | --- | --- |
| Candidate quản lý CV | `candidate.cv-ai-status` | CV thuộc ứng viên và revision hiện hành. Một request cho cả danh sách. |
| Candidate gợi ý việc làm | `candidate.recommendation-status` | Lượt gợi ý thuộc ứng viên, khóa đầu vào, CV chính, danh mục, cấu hình và phiên bản công khai. |
| Recruiter danh sách và chi tiết hồ sơ | `recruiter.evaluations-status`, `recruiter.evaluation-status` | Quyền quản lý hồ sơ, hash snapshot, JobVersion và định danh đánh giá. Danh sách đọc theo nhóm tối đa 15 hồ sơ. |
| Recruiter chi tiết tin | `recruiter.job-ai-status` | Quyền quản lý tin và đúng JobVersion đang xem. Phiên bản đã bị thay thế trả trạng thái cũ. |

Các endpoint GET trả mảnh Blade dưới dạng JSON với `Cache-Control: private, no-store`. Chúng đọc database và cấu hình, giữ middleware và quyền hiện có. Mảnh kết quả dùng văn bản AI đã lưu cho chủ sở hữu. PDF, raw OCR, bằng chứng CV và đường dẫn lưu file nằm ngoài phản hồi polling. Các POST yêu cầu phân tích lại, làm mới gợi ý và đánh giá vẫn dùng nghiệp vụ cũ. Khi được gọi qua Fetch, chúng trả mảnh Blade để kích hoạt lại polling tại chỗ.

`public/js/ai-status.js` chờ 3 giây giữa các lượt đang xử lý, chuyển sang 10 giây sau một phút và giãn tối đa 30 giây khi gặp lỗi. Polling dừng khi tác vụ kết thúc hoặc phiên truy cập hết hạn. Khi tab bị ẩn, request kiểm tra đang chạy được hủy và bộ hẹn giờ tạm dừng. Danh sách Recruiter giữ nguyên các hàng và thứ tự đã tải để tránh thay bộ lọc hoặc vị trí thao tác.

Polling kiểm tra stale theo dữ liệu và digest đã lưu. Thay đổi digest trực tiếp trong Ollama được phát hiện khi mở trang bình thường hoặc khi worker đối chiếu mô hình. Nếu CV chính vừa phân tích xong và chưa có lượt Recommendation hợp lệ, giao diện mời bấm **Kiểm tra lại đề xuất**. Việc tạo lượt mới tiếp tục đi qua luồng yêu cầu hiện có. Worker và schema tiếp tục dùng cấu hình hiện hành.

Kiểm thử MariaDB riêng bằng `php tests/Database/models.php --auth --evaluation` đạt 43 test và 447 assertions. Ba ca tích hợp mới kiểm tra trạng thái CV, lượt Recommendation, nhóm đánh giá Recruiter, JobVersion, quyền, stale và xác nhận các GET không tạo job hay gọi Ollama/OCR.

Kiểm thử `node tests/ai-status-browser.cjs` đạt trên Microsoft Edge headless với fixture HTTP cục bộ. Kịch bản kiểm tra lỗi HTTP 503, tab ẩn, tự cập nhật kết quả, ngừng polling khi hoàn tất, gửi yêu cầu lại qua Fetch và giữ nội dung form ngoài vùng AI.
