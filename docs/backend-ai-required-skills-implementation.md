# Kỹ năng bắt buộc do AI xác định và cách tính điểm mới

Ngày bàn giao: 05/12/2026.

## Chức năng

- Bỏ lựa chọn kỹ năng thủ công trong form tạo/chỉnh sửa và modal xem trước. Backend bỏ qua `skills` gửi từ client; dữ liệu danh mục vẫn phục vụ đối chiếu và tìm kiếm.
- Sau khi tin được duyệt, Queue phân tích đúng JobVersion bằng Qwen3 hiện có. Claim phải qua kiểm tra JSON và bằng chứng. Không chạy lại tin cũ hàng loạt.
- Đối chiếu tên/alias có biên từ Unicode; tránh Java/JavaScript và Git/GitHub. Alias nằm tại `config/job-skill-aliases.php`; CV và Job dùng cùng đối chiếu khi Matching.
- Loại kỹ năng ưu tiên/không bắt buộc, nhận diện tiêu đề nhóm ưu tiên. Mâu thuẫn, bỏ sót kỹ năng đã có trong nguồn, bằng chứng kỹ năng bị loại hoặc danh sách rỗng chưa xác minh làm kết quả không đủ dữ liệu tính điểm.
- Với câu liệt kê bắt buộc mà AI chỉ trả một phần, có thể dùng cả câu gốc chứa bằng chứng đã xác minh để tách tên theo danh mục. Không thêm kỹ năng từ câu khác, không tạo bằng chứng giả.
- Kỹ năng chốt được ghi `job_version_skills` cùng transaction với JSON và kiểm tra processing token. Không đổi nội dung tin hoặc published pointer.
- Recommendation và Evaluation dùng chung `matchJobSkills`: có kỹ năng tính 60% Semantic + 40% Skill; không có kỹ năng bắt buộc đã xác minh tính 100% Semantic, Skill = NULL/N/A. Thiếu dữ liệu không được coi là Skill = 0.
- Trang gợi ý và đánh giá hiển thị cách tính thực tế, N/A và kỹ năng. Polling tiếp tục dùng dữ liệu đã lưu.

## Dữ liệu và migration

`ai_analysis_result.skill_resolution` có `version=required-1`, `state=required|none|insufficient`, danh sách claim không khớp danh mục, mã kỹ năng bị loại/bỏ sót/mâu thuẫn. `preferred_skills` mới là mảng rỗng sau chuẩn hóa; giữ key để đọc tương thích lịch sử.

Migration đã chạy: `2026_12_05_100000_allow_semantic_only_matching`.

- `recommendation_items.skill_score` cho phép NULL. CHECK chỉ cho NULL khi tổng bằng Semantic và matched/missing rỗng.
- Evaluation chỉ cho completed với Skill NULL khi `formula_version=v2-semantic-only`, tổng bằng Semantic và hai mảng rỗng; các yêu cầu đủ trường khác được giữ.
- Công thức có kỹ năng dùng `v2-required`. Recommendation run dùng phiên bản họ thuật toán này vì mỗi run có nhiều tin; item phân biệt phương pháp bằng Skill NULL và giải thích. Item không có cột formula riêng và CHECK không truy vấn bảng cha.
- Giữ nguyên số bảng, không sửa điểm lịch sử hoặc backfill. Rollback bị chặn khi đã có dữ liệu ngữ nghĩa thuần.
- Tin lịch sử có pivot kỹ năng vẫn đọc được. Tin lịch sử rỗng chưa có metadata không tự chuyển sang semantic-only. Fingerprint chứa cấu hình công thức, alias và dữ liệu phân tích nên kết quả cũ không được dùng như kết quả mới.

## File chính

- Thêm `app/Services/AIJobSkillService.php`, `config/job-skill-aliases.php` và migration nêu trên.
- Sửa `AIJobAnalysisService`, `AIOllamaService`, `AIMatchingService`, `AIRecommendationService`, `AIApplicationEvaluationService`, điểm tích hợp alias trong `AIResumeAnalysisService`, `JobCatalog`, `JobInput`, `RecruiterJobService`, `config/ai.php`.
- Sửa form, partial kết quả AI, trang gợi ý/đánh giá, `job-review.js/css`; bỏ `job-skills.js` không còn dùng.
- Tái sử dụng fixtures, cập nhật kỳ vọng tests và thêm `AIRequiredSkillsTest`; cập nhật `docs/database-design.md`.

## Kiểm thử

Lệnh: `php tests/Database/models.php --auth --required-skills`.

- MariaDB riêng, chạy tuần tự: **92 đạt, 0 lỗi, 1 bỏ qua; 960 assertions**, 49,258 giây. Bài bỏ qua là corpus live cũ cần cờ opt-in; đã chạy smoke thật riêng bên dưới.
- Bao gồm alias/biên từ, ưu tiên, rỗng hợp lệ, ngoài danh mục, JSON/pivot lệch, lưu NULL và CHECK, chống đánh giá trùng, dữ liệu cũ, phân quyền, stale/token, gửi duyệt, CV Analysis và Screening không xử lý điểm thiếu.
- Runner xác nhận schema và lịch sử migration database chính không thay đổi trong quá trình test. Sau khi tests đạt mới áp dụng đúng migration đã duyệt vào database chính.
- Blade biên dịch thành công; JavaScript kiểm tra cú pháp thành công.

Smoke thật: `php tests/Support/job-required-skills-smoke.php`. Chỉ dữ liệu giả trong bộ nhớ, không tạo CV/tin thật. Qwen3 1.7B, không đổi model. JSON nằm tại `ai-required-skills-smoke.json`, kết quả lần đầu giữ ở `ai-required-skills-smoke-before.json`.

| Mẫu | Kết quả cuối | Kỹ năng chốt | Thời gian |
|---|---|---|---|
| PHP/Laravel/MySQL, Docker ưu tiên | required | Laravel, PHP, MySQL | 8,359 giây |
| ReactJS/TypeScript, Docker ưu tiên | insufficient | React, TypeScript; một claim kỹ năng bị loại do bằng chứng | 6,091 giây |
| Chỉ Docker ưu tiên, không yêu cầu kỹ năng | none | Rỗng hợp lệ | 4,445 giây |
| UnknownToolXYZ bắt buộc | insufficient | Rỗng, ngoài danh mục | 3,670 giây |

Đây là kiểm tra chức năng và bốn mẫu smoke, không phải đánh giá chất lượng AI chính thức. Không công bố tỷ lệ trích xuất tổng quát từ các mẫu này.

## Sử dụng và giới hạn

1. Dừng worker AI cũ bằng Ctrl+C và chạy lại: `php artisan queue:work ai --queue=ai --tries=3 --timeout=330 --sleep=2`. Worker dài hạn cần nạp code mới; không chạy thêm worker thứ hai.
2. Tạo/chỉnh sửa tin, viết rõ yêu cầu bắt buộc và ưu tiên ở các câu/dòng riêng, gửi duyệt. Sau Admin duyệt, xem tab Phân tích AI.
3. Khi AI hoàn thành và kỹ năng đủ căn cứ, dùng Kiểm tra lại đề xuất hoặc yêu cầu đánh giá hồ sơ tương ứng. Không tự động cập nhật toàn bộ điểm lịch sử.
4. Qwen3 1.7B vẫn có thể bỏ sót hoặc trả sai bằng chứng, như mẫu tiếng Anh. Trường hợp này hiện chặn tính điểm; không thể tuyên bố mọi tin đều phân tích thành công.
5. Câu trộn bắt buộc và ưu tiên phức tạp, điều kiện phủ định phức tạp, OR và kỹ năng ngoài danh mục có thể cần làm rõ nội dung; chưa triển khai bộ phân tích AND/OR. Danh sách rỗng cần bằng chứng để tránh nhầm với AI bỏ sót.
6. Giữ cơ chế Screening đang có trong source; không thay đổi quyết định tự động/thủ công ở bước này. Chỉ kết quả hợp lệ mới được chuyển tiếp sang Screening.


## Cập nhật đã chốt: gộp tất cả kỹ năng trong yêu cầu (05/12/2026)

Phần này thay thế quy tắc loại ưu tiên ở trên cho các phân tích mới.

- Qwen chỉ nhận một danh sách `required_skills` trong JSON Schema mới. Không còn phân loại bắt buộc/ưu tiên; tên hiển thị là **Kỹ năng yêu cầu**. Docker trong “Docker là lợi thế” cũng tham gia tính điểm nếu được trích xuất có bằng chứng.
- Chỉ chốt kỹ năng trong mục yêu cầu ứng viên, khớp danh mục/alias; không lấy từ chức danh hoặc nhiệm vụ. Bỏ toàn bộ bộ lọc optional, tiêu đề ưu tiên và xung đột mandatory/optional.
- Giữ `preferred_skills=[]` ở JSON lưu để đọc tương thích; không yêu cầu Qwen sinh trường này. Metadata mới `skill_resolution.version=requirements-2`, model marker `/requirements-2`; fingerprint đổi qua `ai.matching.job_skill_policy`.
- Giữ cách tính 60/40 khi có kỹ năng và ngữ nghĩa 100% khi rỗng đã xác minh; lỗi bằng chứng/bỏ sót/ngoài danh mục vẫn không tự nhận điểm. Không thêm migration, không backfill tin V96/V97 hoặc kết quả cũ.
- Chỉ chạy bộ trọng tâm: `php tests/Database/models.php --auth --job-skills-only` — **10/10 đạt, 66 assertions**, 3,640 giây trên MariaDB riêng; kiểm tra trích xuất, alias, schema, bỏ sót, hai cách tính, lưu Recommendation/Evaluation, đồng bộ pivot và timestamp.
- Smoke Qwen3 thật, dữ liệu giả (`docs/ai-all-skills-smoke.json`): tiếng Việt nhận Laravel/PHP/MySQL/Docker (8,249s); tiếng Anh nhận React/TypeScript/Docker (4,009s); không có kỹ năng trả `none` (3,933s); kỹ năng ngoài danh mục trả `insufficient` (3,017s). Mẫu chỉ có Docker ưu tiên vẫn bị model bỏ sót, trả `insufficient` (4,439s). Đây là giới hạn còn tồn tại, không công bố thành công tuyệt đối.
- Cần dừng và chạy lại worker AI đang dùng để nạp code. Không chạy thêm worker thứ hai. Tin đã phân tích trước cập nhật giữ nguyên dữ liệu; các phân tích mới dùng chính sách gộp kỹ năng.


### Sửa điều kiện chặn claim dư — requirements-2.1

- Không vô hiệu hóa danh sách kỹ năng đã xác minh chỉ vì có claim khác bị loại, ngoài mục yêu cầu hoặc không khớp danh mục.
- Vẫn chặn nếu quét danh mục phát hiện kỹ năng nguồn bị bỏ sót. Danh sách rỗng có claim lỗi/không khớp vẫn không được nhận ngữ nghĩa thuần.
- `ai.matching.job_skill_policy=requirements-2.1` làm mới fingerprint; không đổi trọng số, schema hoặc điểm cũ.
- Test trọng tâm: 11/11 đạt, 72 assertions, 4,868 giây; MariaDB riêng.
- Đối chiếu chỉ đọc JobVersion 104: trạng thái lưu `insufficient`; tính lại trong bộ nhớ trả `required`, đủ PHP/Laravel/MySQL/REST API/Git/Docker, không bỏ sót. Chưa ghi lại JSON của V104, không chạy Qwen hay retry hàng loạt.

### Bổ sung kỹ năng bị Qwen bỏ sót — requirements-2.2

- Thay thế việc chỉ chặn kỹ năng bị bỏ sót bằng đối chiếu tên/alias có biên từ trong mục yêu cầu ứng viên. Kỹ năng bổ sung phải có trích dẫn nguyên văn nguồn; không lấy từ mô tả nhiệm vụ hoặc tự suy diễn.
- Loại trùng theo mã kỹ năng. Không nhận Git từ GitHub hoặc Java từ JavaScript. Giữ kiểm tra bằng chứng và điều kiện danh sách rỗng chưa đủ dữ liệu.
- Ghi `source=catalog_evidence` cho claim bổ sung; metadata có `resolver_version=requirements-2.2` và `supplemented_skill_ids`. Cấu hình `job_skill_policy=requirements-2.2` cập nhật fingerprint, giữ công thức Matching hiện có.
- File sửa: `app/Services/AIJobSkillService.php`, `config/ai.php`, `tests/Feature/AIRequiredSkillsTest.php` và báo cáo này.
- Kiểm thử trọng tâm: `php tests/Database/models.php --auth --job-skills-only` đạt **12/12 tests, 86 assertions**, 4,581 giây trên MariaDB riêng. Kiểm tra cú pháp Service đạt. Không chạy toàn bộ suite hoặc thử Qwen thật lại trong lần sửa này.
- Đối chiếu chỉ đọc V107: JSON đang lưu là `insufficient`; chạy resolver mới trong bộ nhớ cho `required`, đủ PHP, Laravel, MySQL, REST API, Docker và Git; Git (mã 2) được bổ sung từ nguồn. Không ghi lại JSON hoặc điểm production, không retry hàng loạt.
- Dừng worker cũ rồi chạy lại lệnh ở mục hướng dẫn để nạp code mới. Kết quả đã lưu không tự đổi; phân tích mới sử dụng resolver mới. Các giới hạn về kỹ năng ngoài danh mục và điều kiện AND/OR vẫn còn.

### Kỹ năng ngoài danh mục — requirements-2.3 (05/12/2026)

- Có kỹ năng hợp lệ: chỉ dùng danh sách khớp danh mục để tính 60% ngữ nghĩa + 40% kỹ năng; giữ các claim không khớp trong metadata để giải thích.
- Có claim kỹ năng đã xác minh bằng chứng nhưng không có kỹ năng nào khớp: dùng công thức `v2-semantic-only`, Skill Score NULL/N/A. Lưu `state=none` kèm `semantic_only_reason=outside_catalog` để phân biệt với tin không yêu cầu kỹ năng.
- Danh sách rỗng có lỗi bằng chứng hoặc claim kỹ năng bị validator loại vẫn là `insufficient`. Không thay JSON validator, xử lý lỗi Ollama hay điều kiện đủ đầu vào embedding.
- Nâng fingerprint qua `job_skill_policy=requirements-2.3`. Không migration, không sửa điểm cũ và không tự backfill JOB13. Kết quả lịch sử giữ nguyên; cần phân tích mới để áp dụng chính sách mới.
- File sửa: `AIJobSkillService`, `AIMatchingService`, `config/ai.php`, `resources/views/employer/job-ai-status.blade.php`, `tests/Feature/AIRequiredSkillsTest.php`.
- Kiểm thử: `php tests/Database/models.php --auth --job-skills-only` đạt 13 tests, 94 assertions (8,007 giây), MariaDB riêng. Bao gồm kỹ năng ngoài danh mục, kết hợp PHP hợp lệ, bằng chứng sai, hai công thức, lưu Recommendation/Evaluation và pivot. Hai Service kiểm tra cú pháp đạt. Không gọi Qwen thật trong lần này.
- Khởi động lại worker hiện tại để nạp code mới, không chạy thêm worker thứ hai. Điểm kỹ năng chỉ đại diện các kỹ năng danh mục hỗ trợ, không đại diện toàn bộ yêu cầu ngoài danh mục.

### Sửa JOB07/JOB09/JOB11 — requirements-2.4

Prompt giữ nguyên ngôn ngữ; kỹ năng diễn giải sai chỉ được thay bằng evidence thật có tên/alias danh mục. Phủ định rõ không yêu cầu kỹ năng được xác minh từ nguồn, với danh sách yêu cầu chung hạn chế và chặn điều kiện mâu thuẫn. Bump fingerprint, không thay schema hoặc backfill dữ liệu.

Kiểm thử trọng tâm: 15 tests, 102 assertions đạt. Qwen thật: ba tin × ba lượt = 9/9 completed, attempt 1; JOB07/JOB09 required, JOB11 none. Chưa chạy lại 156 cặp Matching. Chi tiết: [báo cáo requirements-2.4](ai-experiments-v2/job-analysis-fix-24.md).
