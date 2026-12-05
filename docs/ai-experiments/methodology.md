# Phương pháp thực nghiệm AI — 3.9

## Phạm vi và tính trung thực

Đo trên code thực tế coverage-1, career-4, Qwen3 1.7B, EmbeddingGemma 300M, Matching v1. Không khôi phục 3.6I–3.6J; không chỉnh thuật toán production. Mọi mẫu là giả lập do người xây dựng tập dữ liệu soạn, không phải ứng viên thật.

Chưa có người đánh giá độc lập xác nhận nhãn. `dataset/relevance-labels.csv` có 400 nhãn **đề xuất**, `reviewer_label` để trống. `dataset/extraction-labels.csv` là khung rà soát thông tin cho 40 tài liệu, không phải nhãn chuẩn đã hoàn thiện. Không dùng điểm AI để tạo nhãn. Không công bố Precision/Recall/F1, Precision@5/Recall@5/NDCG@5 như kết quả đánh giá chính thức trước khi duyệt nhãn.

## Dữ liệu

20 CV và 20 Job: Backend, Frontend, Data, DevOps/Cloud, QA, Mobile, Game, UI/UX, quản trị hệ thống/database. 10 CV tiếng Việt scan, 9 tiếng Anh PDF text và 1 tiếng Anh scan. Hai mẫu sinh viên; một mẫu lặp nội dung. Mỗi mẫu một trang, nội dung ngắn có kiểm soát, không đại diện đầy đủ CV thực tế nhiều trang/phức tạp. Ngôn ngữ và loại PDF có tương quan trong tập này nên không suy luận riêng ảnh hưởng ngôn ngữ/OCR.

Manifest chứa văn bản nguồn, kỹ năng Recruiter chọn, lĩnh vực, định dạng. PDF scan là ảnh JPEG thật, không có lớp chữ ẩn; ảnh tạo bằng GD/Arial và đưa vào PDF. Text PDF tiếng Anh dùng Helvetica. Job là văn bản, không yêu cầu file PDF.

Tên CV01…20 trong bộ này không phải CV03/CV04 production ở các trao đổi trước. Nhãn đề xuất dựa trên nghề/family/kỹ năng do người soạn đã biết: cùng nghề=3, cùng family=2, có giao kỹ năng=1, còn lại=0. Đây chỉ là trợ giúp gán nhãn, có thiên lệch cấu trúc và phải được sửa độc lập, đặc biệt hai lĩnh vực nghiệp vụ khác nhau cùng nghề.

### Quy trình duyệt nhãn trước đánh giá

1. Người đánh giá đọc PDF/văn bản nguồn và yêu cầu tin, không xem điểm AI/JSON output/ranking trước khi gán nhãn.
2. Điền nhãn 0–3, reviewer_id, reviewed_at và status=confirmed; không mặc nhiên chấp nhận suggested_label. Nên có hai người gán độc lập, thảo luận bất đồng và lưu quyết định.
3. Với trích xuất, tách thông tin nguyên tử theo section, điền confirmed_facts_json; rà cả mục rỗng và tên kỹ năng đồng nghĩa. Khung hiện tại chưa mô tả đủ mọi fact.
4. Chỉ sau khi đóng băng nhãn mới đối chiếu output, tính chỉ số. Không sửa nhãn sau khi xem điểm để làm đẹp kết quả.

## Sáu phương pháp xếp hạng

- Keyword: token Unicode viết thường, tách theo ký tự ngoài chữ/số/+/#/dấu chấm; không dịch, stemming, stopword hoặc synonym. Query là vai trò + kỹ năng tuyển dụng + nhiệm vụ Job. Điểm = 100 × số token query có mặt trong CV nguồn / tổng token query duy nhất. Đây là baseline đơn giản, có lợi thế dùng văn bản nguồn sạch ngay cả CV scan, không phải mô phỏng search production.
- Skill: gọi `AIMatchingService::matchSkills()` với kỹ năng CV đã kiểm chứng/chuẩn hóa và kỹ năng Job do Recruiter chọn trong manifest.
- Semantic: dùng `embeddingTexts()` và `AISemanticSimilarityService::compare()` production, không viết lại cosine, chia đoạn hoặc tổng hợp vector.
- 50/50 và 40/60 chỉ kết hợp điểm trong bảng thử nghiệm; 60/40 gọi totalScore production. Không cập nhật config trọng số.
- Mỗi CV xếp hạng tối đa 20 Job, giảm dần theo điểm, hòa điểm thì job_id tăng dần. Xuất đủ hạng, không chỉ top 5.
- Phân tích chính dùng cùng tập cặp có đủ cả Skill và Semantic cho mọi phương pháp. Cặp unavailable giữ dòng, điểm thiếu để trống, không đổi thành 0. Keyword vẫn xuất điểm thô nhưng loại cặp unavailable khỏi bảng xếp hạng chung. Khi có nhãn phải báo thêm coverage và không bỏ các relevant Job khỏi mẫu số Recall toàn bộ 20 tin.

### Công thức chỉ số sau xác nhận nhãn

Relevant = nhãn ≥2. P@5 = relevant trong top5 / 5 (thiếu slot là không relevant); Recall@5 = relevant trong top5 / tổng relevant của 20 tin. CV không có relevant: Recall và NDCG không xác định, loại khỏi macro tương ứng và báo số lượng. DCG@5 = tổng `(2^label − 1) / log2(rank+1)`; IDCG lấy 5 nhãn cao nhất của toàn bộ 20 tin. NDCG=DCG/IDCG. Macro trung bình theo CV, không mặc định 60/40 tốt nhất.

Trích xuất: đối chiếu fact nguyên tử một-một, cùng section và ý nghĩa, không chỉ khớp chuỗi. TP đúng, FP không có/nhóm sai, FN bỏ sót. Sai nhóm có thể là FP ở nhóm đích và FN ở nhóm nguồn; giữ quy tắc nhất quán. Precision=TP/(TP+FP), Recall=TP/(TP+FN), F1=2PR/(P+R); mẫu số 0 để N/A. Claim bị validator loại không tự coi là FP đầu ra đã lưu; thống kê riêng raw response và validated JSON. Các bước này **chưa thực hiện** vì nhãn chưa duyệt.

## Đo thời gian và môi trường

`performance-results.csv` đo bằng hrtime: parser riêng, OCR riêng, pipeline đọc PDF production, Qwen CV/Job, tổng CV (pipeline+Qwen), từng cặp embedding+matching và batch20. Pipeline scan đã bao gồm OCR; OCR standalone là phép đo chẩn đoán bổ sung, không cộng lần nữa vào tổng CV. Raw Ollama response có load_duration/prompt_eval/eval nếu model cung cấp.

Batch20 là vòng gọi matching dịch vụ trên 20 tin, **không phải thời gian end-to-end AIRecommendationService qua Queue/database**. Không đo thời gian chờ Queue; để trống, không ghi 0. Queue được fake, không dispatch; Screening tắt trong DB test. Kết quả đầu tiên không được gọi là cold boot máy: ghi load_duration thực tế và cache hit/miss, không tự dừng Ollama/worker thật.

Cache `array` riêng tiến trình, không xóa cache production. Có một lần lặp CV01–JOB01 kiểm chứng cache_hit=true. Phần RAM là PHP peak allocation và working set của các tiến trình liên quan, không phải toàn RAM máy; GPU/VRAM lấy mẫu nvidia-smi mỗi 2 giây, bắt đầu sau vài mẫu đầu. CPU tính xấp xỉ từ delta CPU time, không cô lập process bên ngoài; không coi là profiling chuẩn tuyệt đối. Truy vấn tổng RAM qua CIM bị từ chối, ghi chưa đo. Hardware/runtime/model digest xem hai file environment-*.json.

Thống kê thời gian riêng các mẫu thành công: n, lỗi, min/mean/max; P95 nearest-rank khi n≥20, nếu ít hơn để trống. Không suy ra SLA từ một lượt đo.

## Tái lập

Từ gốc dự án: `php tests/Database/models.php --auth --ai-experiment`. Bộ chạy tạo MariaDB test ngẫu nhiên, migrate **chỉ DB test**, không seed/reset db_job; sau cùng kiểm tra schema/history production không đổi và xóa DB test. Không có migration mới. File dataset/output nằm docs để bàn giao; file PDF tạm trong Storage fake.

Tài nguyên: chạy `powershell -NoProfile -ExecutionPolicy Bypass -File tests/Support/measure-ai-resources.ps1` trong terminal riêng. Tạo `docs/ai-experiments/resources.stop` để kết thúc. Trước một lượt mới cần lưu cả thư mục kết quả cũ ra ngoài phạm vi xuất để tránh ghi đè; script không tự xóa nhãn đã gán. Bỏ stop file trước khi lấy mẫu mới.

Kiểm thử lỗi: `php tests/Database/models.php --auth --ai-experiment-regression`. Đây là kiểm thử phần mềm có mock lỗi, tách khỏi chất lượng mô hình thật. Không tự retry tác vụ production. Chưa đánh giá chất lượng trên corpus bên ngoài hoặc nhãn chuyên gia đã duyệt.
