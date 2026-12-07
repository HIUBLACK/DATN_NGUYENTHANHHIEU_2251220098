# Bổ sung hoàn thiện thực nghiệm 3.9

## Ground Truth và công cụ tính chỉ số

Đã xuất bộ CSV Excel UTF-8 không có điểm AI/nhãn đề xuất: [hướng dẫn](review/README.md), documents (40), relevance (400), extraction-facts (280), extraction-adjudication (280). Bảng đối chiếu claim chỉ được mở sau khi đóng băng facts. Nhãn hiện chưa xác nhận, không tự gán status confirmed.

`tests/Support/ai-experiment-review.php` tính chỉ số từ kết quả đã lưu, không gọi model hoặc database:

- `ranking`: P@5, Recall@5, NDCG@5 từng CV và macro sáu phương pháp; relevant≥2, NDCG gain 2^label−1. Thiếu slot vẫn chia 5; Recall mẫu số toàn bộ20 tin.
- `extraction`: TP/FP/FN, Precision/Recall/F1 từng nhóm, cần đối chiếu fact–claim một-một do người đánh giá xác nhận; không tự dùng exact string để thay phán đoán ngữ nghĩa.
- Chặn thiếu/nhãn chưa duyệt/ID trùng/ngoài phạm vi/cặp đối chiếu trùng. Test tính toán dùng fixture riêng: 1 test đạt, 9 assertions. Thử trên review thật chưa xác nhận: từ chối đúng, không xuất chỉ số chính thức.

Chưa thể phân tích ranking đúng/sai chính thức khi thiếu nhãn độc lập. Các nhận xét hiện là quan sát, không phải kết luận AI vượt trội. [Các trường hợp bỏ sót thực tế](extraction-case-review.md).

## Recommendation qua Queue thật

[Kết quả máy đọc](queue-end-to-end.json), [log worker](queue-worker-output.txt), [JUnit](queue-tests.xml).

Tạo fixture 1 Candidate, 20 Job đã duyệt trên MariaDB test riêng, dùng PDF/JSON đã đóng băng từ corpus gốc; không gọi lại Qwen. Tắt Screening/Evaluation tự động khi chuẩn bị. Sau commit, khôi phục queue manager thật, gọi AIRecommendationService::page() để tạo run; bảng queue_jobs chứa tác vụ thật. Chạy `Artisan::call('queue:work', ...)` với database queue ai thật, stop-when-empty, một worker **trong cùng tiến trình test**, không giả lập handle/process. EmbeddingGemma thật, database cache lock test, không chạm queue production.

| Chỉ số | Kết quả |
| --- | ---: |
| Số lượt đo | 1 |
| Thời gian tạo run/enqueue | 0,091370 giây |
| Worker từ lúc gọi đến thoát | 10,707623 giây |
| End-to-end từ yêu cầu page đến worker hoàn tất | 10,798993 giây |
| Trạng thái run | completed |
| Kết quả lưu | 20 |
| Job còn trong queue test | 0 |
| Worker exit code | 0 |

Event từng tác vụ có started_after_seconds và processing_seconds. Tác vụ đầu bắt đầu khoảng 0,221658 giây sau mốc yêu cầu, không có backlog chủ động. Không lấy `started_after_seconds` của tác vụ thứ20 làm queue waiting vì các tác vụ được xâu chuỗi sau commit. Chưa đo riêng queue waiting cho từng tác vụ, cold boot worker ngoài tiến trình hoặc P95 nhiều lần. Lượt này bổ sung phép đo end-to-end còn thiếu ở báo cáo ban đầu, không thay số batch20 cũ.

Test queue đạt 1 test/5 assertions. Lần chuẩn bị fixture đầu dùng sai tên thuộc tính revision_number và bị FK/NOT NULL chặn; đã sửa thành revision đúng schema, chạy lại đạt. Không sửa Model/schema để phục vụ test.

Tái lập: `php tests/Database/models.php --auth --ai-queue-experiment`. Chỉ dùng test DB, môi trường bootstrap từ bộ chạy riêng. Dữ liệu fixture được dọn khi DB test bị xóa; giữ log/kết quả đo.

## Đối chứng khó và minh chứng

[Tập khó và nhận xét](hard-cases/README.md): 5 CV/5 Job, 25 cặp, ngữ nghĩa khác từ khóa, khác kinh nghiệm, nhồi từ khóa, khác ngôn ngữ và một CV với nhiều Job. Giữ nguyên corpus ban đầu. 25 cặp đã có điểm thật; chưa có nhãn độc lập. Không gộp đánh giá thống kê với tập gốc.

[Mã nguồn tiêu biểu](code-evidence.md) được trích trực tiếp bằng Reflection, cùng Prompt/schema/JSON thật trong outputs và [test xử lý lỗi](error-test-results.md). Không viết lại thuật toán production.

**Chưa hoàn tất phần đánh giá chất lượng chính thức:** cần người đánh giá điền và xác nhận nhãn. Không có Precision/Recall/F1 hoặc top-5 chính thức cho đến khi đủ điều kiện. Công cụ đã sẵn sàng tính mà không chạy lại AI. Không thay source production, model, trọng số, database/schema hoặc nghiệp vụ.
