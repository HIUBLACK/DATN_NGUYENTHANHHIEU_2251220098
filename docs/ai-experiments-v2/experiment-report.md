# Thực nghiệm AI VIEJOB — phiên bản v2

**Lượt chạy lại đầy đủ requirements-2.4:** 144/156 cặp có điểm, 12 cặp JOB13 chưa đủ dữ liệu; JOB07/JOB09/JOB11 đã xử lý đúng. Xem [báo cáo và bộ kết quả mới](full-rerun-20261205-070455/report.md). Các bảng bên dưới giữ nguyên lần đo 2.3 để đối chứng.

**Cập nhật sau thực nghiệm:** đã sửa và kiểm chứng riêng JOB07/JOB09/JOB11 trên requirements-2.4: 9/9 lượt phân tích lưu thành công. Xem [báo cáo sau sửa](job-analysis-fix-24.md). Số liệu 156 cặp dưới đây vẫn là kết quả gốc requirements-2.3, chưa chạy lại sau sửa.

Ngày đo: 05/12/2026. Nguồn: 12 CV PDF và 13 tin trong docs/ai-test-dataset. Dữ liệu giả lập độc lập với db_job. Code dùng requirements-2.3, coverage-1, career-4, Qwen3 1.7B và EmbeddingGemma 300M; không dùng lại kết quả thực nghiệm v1.

## Kết quả chính

| Hạng mục | Kết quả thực tế |
|---|---:|
| Tin được tạo, gửi duyệt và phê duyệt qua Service | 13/13 |
| Job AI completed | 11/13 |
| Job AI failed sau retry | 2/13: JOB07, JOB09 |
| CV upload và AI completed | 12/12 |
| PDF scan/mixed dùng OCR thật | CV06, CV10, CV11 |
| Cặp CV–Job đã ghi nhận | 156/156 |
| Tính được điểm | 120/156 (76,92%) |
| Chưa tính được điểm | 36/156 (23,08%) |
| Công thức 60/40 | 108 cặp |
| Công thức semantic-only | 12 cặp JOB13 |
| Recommendation qua Queue thật | 12/12 run completed, mỗi run 10 kết quả |
| Ứng tuyển và Evaluation thật | 4/4 completed |
| Đối chiếu hash CV snapshot | 4/4 khớp |
| Evaluation khớp Matching cùng CV–JobVersion | 4/4, sai số lưu thập phân <=0,01 |

Đây là kiểm thử tích hợp Services + MariaDB + Queue + Ollama thật, **không phải E2E trình duyệt**. Không có Playwright; chưa chụp màn hình hay xác nhận tương tác bằng trình duyệt. Luồng đăng ký tài khoản không được kiểm thử live; tài khoản/doanh nghiệp dựng bằng fixture trong database riêng.

## Trạng thái theo Job

| Job | AI | Kỹ năng | Matching trên 12 CV |
|---|---|---|---|
| JOB01–JOB06 | completed | required | 72 cặp 60/40 |
| JOB07 | failed | Chưa có kết quả hợp lệ | 12 cặp không điểm |
| JOB08 | completed | required | 12 cặp 60/40 |
| JOB09 | failed | Chưa có kết quả hợp lệ | 12 cặp không điểm |
| JOB10 | completed | required | 12 cặp 60/40 |
| JOB11 | completed | insufficient | 12 cặp không điểm |
| JOB12 | completed | required | 12 cặp 60/40 |
| JOB13 | completed | none/outside_catalog | 12 cặp semantic-only, Skill NULL |

JOB07: raw Qwen dịch claim sang tiếng Anh (`Use Python`) nhưng trích dẫn bằng tiếng Việt. Điều kiện claim nằm trong evidence không đạt, cuối cùng unsupported_ai_claim. JOB09 cũng thất bại evidence sau 3 lượt. Không sửa prompt/validator hoặc chạy lại để lựa chọn lần tốt hơn.

JOB11 được thiết kế để kiểm tra semantic-only nhưng kết quả thực tế không đạt kỳ vọng: có claim từ mô tả không nằm trong yêu cầu, danh sách kỹ năng hợp lệ rỗng, resolver giữ insufficient. Đây là hạn chế cần xử lý ở nhiệm vụ khác; không đổi thuật toán trong thực nghiệm.

JOB13 khác đề bài 2.2 vì source đã chuyển 2.3 theo quyết định mới: claim UnknownToolXYZ có bằng chứng nhưng ngoài danh mục được tính ngữ nghĩa thuần. Không coi việc này là lỗi hoặc gán Skill=0.

## Kiểm thử phần mềm và tính nhất quán

- Runner live: 1 test, 2 assertions đạt; assertions này kiểm tra database test và đủ 156 cặp, **không có nghĩa mọi phân tích đều thành công**.
- e2e-test-results.csv: 53 checkpoint PASS, 2 FAIL. Hai FAIL là trạng thái chưa hoàn thành JOB07/JOB09 tại thời điểm quan sát ban đầu; đã đối chiếu terminal trong JSON.
- consistency-checks.csv: 184 PASS, 2 FAIL; gồm 156 công thức/NULL đúng, 13 đối chiếu pivot, 4 Evaluation cùng nguồn, 13 trạng thái Job. Hai FAIL chính là JOB07/JOB09, không cộng thành hai lỗi độc lập mới.
- Regression: 87 test được liệt kê, **86 đạt, 1 bỏ qua, 0 thất bại**, 870 assertions, 56,023 giây. Test bỏ qua là bộ Qwen smoke opt-in khác. Chi tiết và loại mock/live ở error-test-results.md.
- Screening dưới/bằng/trên ngưỡng, bật/tắt, thiếu điểm, OCR lỗi/stale được kiểm tra bằng regression AI mock. Không bật Screening trên tập live hoặc dữ liệu production.

## Hiệu năng

| Phép đo | n | Trung bình (giây) | Nhỏ nhất | Lớn nhất | P95 |
|---|---:|---:|---:|---:|---:|
| PDF Parser riêng | 12 | 0,01055 | 0,00070 | 0,09830 | Không tính |
| Matching, gồm cả cặp không đủ dữ liệu | 156 | 0,15198 | 0,01755 | 3,51362 | 0,27929 |
| Recommendation qua Queue | 12 | 3,88405 | 3,61357 | 4,48768 | Không tính |
| Evaluation qua Queue | 4 | 2,68259 | 1,38336 | 3,26187 | Không tính |

OCR standalone lặp trên fixture: CV06 1,88045s; CV10 1,86045s; trang scan số 2 của CV11 1,45948s. Đây là đo lại OCR riêng, không cộng vào wall-clock live để tạo tổng giả. Tổng runner live 6 phút 34,826 giây, peak PHP 64 MB.

Các cặp thiếu dữ liệu kết thúc sớm, nên trung bình 156 cặp không phải latency suy luận của 120 cặp có điểm. Recommendation chạy sau Matching có cache đã ấm; không xem đây là benchmark cold start. inference-results.csv ghi load/prompt/generation do Qwen trả về; queue_drain có thể chứa retry tài liệu khác nên không gán toàn bộ thời gian cho một model call. Chưa đo riêng chính xác thời gian chờ từng job hoặc tách embedding HTTP khỏi phần Matching trong lượt live; không tự đặt số liệu.

CPU Intel Core i5-11400H, 12 logical processors; RAM 16.905.977.856 bytes; GPU RTX 3050 Laptop 4 GB; PHP 8.2.0, Laravel 12.70.2, MariaDB 11.5.2, Ollama 0.40.19. Digest model, cấu hình và mẫu tài nguyên nằm trong environment-runtime.json, environment-hardware.json và resource-samples.csv. Số đo tài nguyên có thể bao gồm tiến trình website đang chạy, không khẳng định chi phí riêng thực nghiệm.

## So sánh phương pháp và Ground Truth

ranking-comparison.csv có sáu phương pháp trên **108 cặp đủ hai thành phần**, 9 Job mỗi CV. Thuật toán hiện hành có semantic-only được xếp riêng trên 120 cặp, 10 Job mỗi CV. Không loại âm thầm 36 cặp thiếu điểm; chúng vẫn nằm trong matching-results.csv.

Keyword baseline định nghĩa ở methodology.md, không lấy điểm hoặc kỹ năng AI làm nhãn. Hòa điểm xử lý bằng mã Job. NULL không phải 0. Kết quả hiện tại chỉ là điểm/xếp hạng, chưa đủ để kết luận 60/40 tốt hơn keyword, 50/50 hoặc 40/60.

review/ chứa 12 PDF, 13 Job nguồn, văn bản máy đọc để đối chiếu, 156 hàng relevance trống và bảng thông tin trích xuất theo nhóm. **Chưa có Ground Truth được xác nhận**, vì vậy chưa công bố Precision, Recall, F1, Precision@5, Recall@5, NDCG@5. Completed/validator pass không chứng minh trích xuất đầy đủ, phân nhóm đúng hoặc xếp hạng phù hợp.

## An toàn và bàn giao

Chỉ bổ sung/chỉnh script kiểm thử, fixture và tài liệu. Hash của các file app/config/routes/migrations/views đã ghi nhận không thay đổi trong lượt đo. Database thử nghiệm được runner tạo và dọn riêng; không migrate/reset/seed hoặc chạy lại dữ liệu db_job. Kiểm tra cuối runner xác nhận schema và migration history production giữ nguyên. Không có snapshot toàn bộ dữ liệu production trước/sau để tuyên bố so sánh byte-for-byte; bảo vệ dựa trên cấu hình cô lập và guard kết nối. Email dùng array, không gửi ra ngoài.

Các kết quả raw/normalized, điểm, ranking, log, JUnit và thống kê nằm ngay trong thư mục này. Các giới hạn, lỗi cần xử lý tiếp và checklist ảnh được ghi rõ; không tự sửa chức năng production để làm tăng số lượng PASS.
