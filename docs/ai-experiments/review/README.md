# Bộ CSV gán nhãn độc lập

Mở bằng Excel (UTF-8 BOM) hoặc LibreOffice. Các bảng gán nhãn không chứa điểm AI và không điền sẵn nhãn đề xuất. Không gửi outputs/ hoặc ranking cho người đánh giá trước khi họ chốt nhãn chuẩn.

## Bước 1 — Xác nhận nguồn và Ground Truth

- `documents.csv`: 40 tài liệu gồm văn bản nguồn, đường dẫn PDF cho CV, nhận xét, người đánh giá, thời gian và status.
- `relevance.csv`: 400 cặp, nội dung CV/Job, ô relevance_0_3 để trống. Nhãn 0=không phù hợp, 1=ít phù hợp, 2=phù hợp, 3=rất phù hợp. Tự xem xét nghiệp vụ/kinh nghiệm thay vì chỉ giao từ khóa.
- `extraction-facts.csv`: 280 nhóm thông tin. Điền confirmed_facts_json là mảng các fact nguyên tử có bằng chứng, ví dụ `["PHP", "Laravel"]`. Nhóm thực sự không có fact ghi `[]`, không để trống. Không lấy output AI làm nhãn chuẩn.
- Điền reviewer_id, reviewed_at (ISO 8601), comments; chỉ đặt status=`confirmed` sau khi kiểm tra. Khuyến nghị hai người đánh giá độc lập rồi thống nhất bất đồng. File CSV không kiểm chứng danh tính; người phụ trách chịu trách nhiệm xác nhận thực sự độc lập.

## Bước 2 — Đối chiếu trích xuất sau khi đóng băng facts

`extraction-adjudication.csv` chứa claim AI để đối chiếu, **không phải bảng gán Ground Truth mù**. Chỉ mở sau bước 1. Điền matched_pairs_json là các cặp `[chỉ_số_fact, chỉ_số_claim]`, chỉ số bắt đầu từ 0. Ví dụ `[[0,1],[1,0]]` nghĩa fact0 đúng claim1, fact1 đúng claim0. Mỗi fact/claim dùng tối đa một lần. Không khớp claim không có bằng chứng; sai section tính FP ở nhóm nhận và FN ở nhóm nguồn. Dùng comments ghi bỏ sót/sai nhóm/bịa thông tin.

Tool đọc claim từ `extraction-results.csv` gốc, không tin cột claims_json đã sửa trong CSV đối chiếu. Fact cần được tách ở độ hạt nhất quán với claim; trường hợp một claim có nhiều fact phải được người đánh giá quy định trước, không tùy ý thay quy tắc giữa các tài liệu. Cách đối chiếu một-một hiện tại có hạn chế với claim gộp; ghi rõ hạn chế khi báo cáo.

## Tính kết quả, không chạy lại AI

Tại gốc dự án:

```powershell
php tests/Support/ai-experiment-review.php export
php tests/Support/ai-experiment-review.php ranking
php tests/Support/ai-experiment-review.php extraction
```

Export giữ nguyên các file người đánh giá đã điền. Ranking yêu cầu đủ 400 nhãn 0–3 confirmed, không thiếu/trùng ID. Extraction yêu cầu đủ 280 section fact và đối chiếu confirmed. Chưa đủ sẽ thoát mã 2, không tạo kết quả chính thức. Các file `confirmed-*.csv` chỉ xuất khi hợp lệ; không sửa CSV baseline.

Các chỉ số: P@5 chia cố định 5; Recall dùng tổng relevant nhãn≥2 trong cả20 Job; NDCG dùng gain 2^label−1. Không có relevant: Recall/NDCG=N/A và loại khỏi macro tương ứng, báo số n. F1=2TP/(2TP+FP+FN). Không có mẫu số để trống, không tự gán 100%.

Đã kiểm tra tool bằng fixture nhân tạo riêng (`tests/Unit/AIExperimentReviewTest.php`: 1 test, 9 assertions). Nhãn fixture chỉ kiểm chứng phép tính, không phải xác nhận Ground Truth thực nghiệm. Hiện các file review thật vẫn unreviewed; chưa có kết quả chất lượng chính thức.
