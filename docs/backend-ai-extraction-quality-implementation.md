# Nâng cấp chất lượng trích xuất và đầu vào embedding

Ngày thực hiện: 04/12/2026. Baseline: commit `3f3af1f`, sau khi hoàn tác 3.6I–3.6J. Không khôi phục tính năng AI chọn kỹ năng thay Recruiter.

## Vấn đề đã xác minh

- Prompt CV vừa yêu cầu tối đa 3 mục vừa cho phép 12; schema/validator đều dùng 12. Job chỉ cho 3 mục mỗi nhóm.
- Chỉ Job kiểm tra `done_reason=length`; CV có thể đi đến bước giải mã đầu ra bị cắt.
- Embedding chưa dùng professional_summary, experience_requirements hoặc position/specialization/level từ structured_requirements.
- prepareText cắt ở 6.000 ký tự mà không báo thiếu phần cuối. Loại trùng phân biệt hoa/thường.
- Thử thật thấy IELTS được model xếp vào preferred_skills, dù prompt đã yêu cầu nhóm chứng chỉ. Vì vậy cần bước phân loại lại các trường hợp rõ ràng sau evidence validation.
- Tên preprocessing dài ban đầu vượt giới hạn model_version; đã sửa bằng nhãn ngắn `career-4`, không mở rộng database.

Chưa xác minh trực tiếp CV03/CV04 của người dùng: đợt này không đọc, sửa hoặc chạy lại CV production. Không kết luận nguyên nhân duy nhất của chênh lệch 73/74 trên hai hồ sơ đó.

## File và thay đổi

| File | Nội dung |
| --- | --- |
| AIOllamaService.php | Một nguồn giới hạn cho prompt/schema/validator; prompt ưu tiên nhiệm vụ và nghiệp vụ; chặn CV/Job bị cắt; chuyển claim học vấn/chứng chỉ có bằng chứng về đúng nhóm; loại quyền lợi; giữ đọc JSON CV cũ |
| AIResumeAnalysisService.php | parser_version thêm coverage-1; ghi đúng mã ollama_output_truncated |
| AIJobAnalysisService.php | ai_model_version thêm coverage-1; không đưa trường benefits vào prompt |
| AISemanticSimilarityService.php | Thêm nhóm nghề nghiệp, whitelist structured_requirements; lọc thông tin không phù hợp; loại trùng hoa/thường; quá dài báo lỗi |
| AIMatchingService.php | Chuyển lỗi chuẩn bị đầu vào quá dài thành kết quả unavailable có mã cụ thể |
| config/ai.php | preprocessing_version=career-4 |
| AIExtractionQualityTest.php | Test giới hạn, nhiệm vụ dài, phân nhóm, bằng chứng, dữ liệu cá nhân, độ dài, JSON lịch sử và injection |
| AIJobAnalysisTest.php | Cập nhật kỳ vọng giới hạn Job từ 3 lên 12 |
| tests/Database/models.php | Đưa test mới vào bộ job-analysis |
| tests/Support/extraction-quality-probe.php | Thử nghiệm Qwen và embedding thật bằng dữ liệu giả lập, không thao tác hồ sơ/Queue |

Các Service nằm trong `app/Services`, tests trong `tests/Feature` nếu không ghi đường dẫn riêng.

## Prompt trước và sau

Trước: CV chứa đồng thời “Return at most 3 strongest items per section” và “return up to 12 items”; Job “at most 3” cho mọi section. Chưa hướng dẫn đủ rõ về nghiệp vụ, nhiệm vụ và phân loại học vấn.

Sau: bỏ giới hạn mâu thuẫn; prompt lấy bảng giới hạn từ cùng hàm sectionLimits mà schema và validator sử dụng:

| CV | Giới hạn | Job | Giới hạn |
| --- | ---: | --- | ---: |
| technical_skills | 12 | required_skills | 12 |
| professional_roles | 4 | preferred_skills | 8 |
| work_experience | 12 | professional_roles | 4 |
| projects | 8 | responsibilities | 12 |
| professional_summary | 4 | experience_requirements | 8 |
| education | 4 | education_certifications | 6 |
| certifications | 4 | other_requirements | 4 |

Prompt yêu cầu duties/business domain/technologies/outcomes, mục đích và nhiệm vụ dự án; không chỉ tên công ty/thời gian. Không dịch, diễn giải, ghép các câu xa nhau hoặc suy luận dữ kiện. text vẫn phải nằm trong evidence và evidence phải nằm trong văn bản nguồn. Dữ liệu tài liệu là untrusted, không có quyền ra lệnh. Giới hạn là tối đa, không phải số mục phải tạo đủ.

Giữ context, timeout và output_tokens hiện hành. Đầu ra `done_reason=length` không hoàn thành; lỗi được retry theo cơ chế hiện có. Giới hạn nguồn Qwen vẫn tối đa 16.000 ký tự (cấu hình mặc định 10.000), đầu ra tối đa 3.000 token; không tuyên bố bao phủ toàn bộ CV dài. rejected_claim_count=0 chỉ chứng minh các claim trả về qua validator, không chứng minh đủ thông tin.

## Embedding trước và sau

Trước: kỹ năng danh mục, CV technical_skills/roles/experience/projects; Job required/preferred/roles/responsibilities. Sau thêm CV professional_summary; Job experience_requirements và position/specialization/level từ structured_requirements. Kỹ năng danh mục vẫn lấy qua pivot trong AIMatchingService.embeddingTexts(), dùng chung cho Recommendation và Evaluation.

Chỉ các trường cho phép, không dump JSON. Học vấn, chứng chỉ/điểm ngoại ngữ, quyền lợi và dữ liệu cá nhân bị lọc; claim sai quan hệ text/evidence bị bỏ. Tên riêng đã biết tiếp tục được loại. Trùng chính xác sau chuẩn hóa hoa/thường chỉ giữ một lần, nhưng câu nhiệm vụ chứa kỹ năng vẫn giữ nguyên ngữ cảnh. Thứ tự nhóm ổn định; không sắp xếp lại nội dung nhiệm vụ.

Quá 6.000 ký tự báo embedding_input_too_long thay vì cắt lặng lẽ. Giữ nguyên chia đoạn 1.000 ký tự, trung bình vector theo độ dài, chuẩn hóa L2, cosine và công thức 60/40. Không dùng cosine để xác nhận đáp ứng chính xác số năm/điểm ngoại ngữ.

## Phiên bản, cache và lịch sử

- JSON giữ schema_version=1 vì cấu trúc claim không đổi, thêm extraction_version=coverage-1 để nhận biết quy tắc mới.
- parser_version/ai_model_version mới có hậu tố coverage-1. JSON CV lịch sử được revalidate với giới hạn cũ 12 mục, không bị gắn nhãn trích xuất mới.
- career-4 tách cache khỏi career-2 và career-3 từng thử trước đây. Không xóa toàn bộ cache. Formula vẫn v1, 60/40.
- Cơ chế fingerprint/revision/snapshot/version hiện có tiếp tục kiểm tra stale. Không ghi đè điểm lịch sử hay backfill JSON/pivot thật. Kỹ năng Recruiter chọn vẫn là nguồn Skill Score.

## Thực nghiệm thật

Qwen3 1.7B và EmbeddingGemma 300M chạy local. Bốn CV giả lập cùng tập SQL/Python/Excel và một Job Data Analyst; không dùng thông tin cá nhân. Skill Score trong bảng là đối chứng cố định 100 từ cùng tập kỹ năng, không phải bằng chứng Qwen đã nhận diện đầy đủ kỹ năng trong PDF. Total tính đúng công thức hiện hành. Các test integration riêng kiểm tra Skill Matching và lưu dữ liệu.

Mỗi ô là **Semantic / Skill / Total**:

| Mẫu | Baseline | Chỉ đổi embedding, JSON cũ | Chỉ đổi trích xuất, embedding cũ | Kết hợp |
| --- | --- | --- | --- | --- |
| Kinh doanh, tiếng Việt | 84,75 / 100 / 90,85 | 92,99 / 100 / 95,79 | 90,96 / 100 / 94,58 | 91,09 / 100 / 94,65 |
| Môi trường, tiếng Việt | 75,83 / 100 / 85,50 | 80,63 / 100 / 88,38 | 80,24 / 100 / 88,14 | 78,27 / 100 / 86,96 |
| Backend, tiếng Anh | 63,61 / 100 / 78,16 | 67,26 / 100 / 80,35 | 66,55 / 100 / 79,93 | 65,38 / 100 / 79,23 |
| Dự án sinh viên, tiếng Anh | 58,61 / 100 / 75,16 | 72,71 / 100 / 83,62 | 74,17 / 100 / 84,50 | 71,78 / 100 / 83,07 |

Thời gian lượt ghi nhận: baseline 28,75 giây; embedding-only 0,59 giây; extraction-only 2,95 giây (đọc JSON mới đã lưu); combined 31,74 giây. Không đo peak RAM/VRAM. Khoảng cách business–environment tăng từ 8,92 lên 12,82 điểm trong bản kết hợp. Không ép điểm, không thêm từ khóa riêng cho mẫu; điểm cao hơn không phải tiêu chí duy nhất và cải tiến không tăng điểm mọi mẫu ở mọi giai đoạn.

JSON và bảng điểm giả lập được lưu trong private storage, không trong database. Lượt cuối Job giữ được 5 nhiệm vụ; chứng chỉ IELTS không còn vào nhóm kỹ năng. Mẫu còn nhỏ, một Job; chưa đủ kết luận tổng quát hoặc tái hiện CV03/CV04 thật.

## Kiểm thử tự động và vận hành

Chạy MariaDB riêng, tuần tự:

- `php tests/Database/models.php --auth --job-analysis`: 50 đạt, 1 smoke test cũ bỏ qua có chủ đích; 487 assertions. Thử model thật được chạy riêng bằng probe.
- `php tests/Database/models.php --auth --evaluation`: 56 đạt, 710 assertions.
- PHP lint các Service thay đổi đạt; Pint các file prompt/embedding và test mới đạt.

Test cũ tiếp tục bao phủ CV revision, snapshot, quyền, Queue/retry, Screening, cache và tính nhất quán hai luồng. Hai bộ có test trùng nên không cộng thành số test duy nhất. Mock kiểm tra injection không chứng minh miễn nhiễm mọi prompt injection thực tế. Lỗi thử nghiệm ban đầu gồm kỳ vọng giới hạn Job cũ bằng 3 và tên model_version quá dài; đã sửa và chạy lại.

Chạy probe: `php tests/Support/extraction-quality-probe.php embedding` dùng JSON baseline đã lưu; `combined` gọi Qwen thật; `extraction` dùng JSON combined và Service cũ xuất từ commit baseline. Muốn tái tạo baseline phải chạy mode baseline trên code cũ hoặc checkout riêng; không chạy baseline trên code mới rồi gọi đó là kết quả trước nâng cấp. File đối chứng `storage/app/private/BaselineSemanticService.php` là bản AISemanticSimilarityService tại 3f3af1f chỉ đổi tên class, không được ứng dụng nạp khi vận hành.

Khởi động lại worker AI để nạp code mới. Không tự chạy lại các CV/tin completed. Muốn đo CV03/CV04 thật: sao chép dữ liệu được phép dùng vào database test riêng, giữ nguyên phiên bản nguồn, tắt Screening trong test, đo bốn giai đoạn; không sửa trạng thái hoặc JSON production để ép chạy lại. Đợt này không gọi Screening/Queue trong probe.

Không thay database, migration, ERD, model AI, danh mục kỹ năng, giao diện, phương pháp gộp vector, công thức điểm hoặc quy trình nghiệp vụ. Bộ lọc theo mẫu ngôn ngữ có thể bỏ quá nhiều hoặc bỏ sót cách diễn đạt lạ; Qwen nhỏ vẫn có thể bỏ nhiệm vụ, trích quá ngắn hoặc phân loại sai. Cần tập kiểm thử nhiều ngành và kiểm tra thủ công trước khi kết luận chất lượng đạt toàn diện.
