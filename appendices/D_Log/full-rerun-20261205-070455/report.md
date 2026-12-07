# Chạy lại 156 cặp — requirements-2.4

Ngày 05/12/2026. Phân tích lại 13 Job và 12 CV từ dữ liệu nguồn bằng Qwen thật, OCR thật và EmbeddingGemma thật. Database test riêng, storage/cache/queue/mail cô lập; không dùng kết quả JSON cũ. Không sửa source nghiệp vụ trong lần đo này.

| Chỉ số | Trước sửa (2.3) | Lượt này (2.4) |
|---|---:|---:|
| Job AI completed | 11/13 | 13/13 |
| CV AI completed | 12/12 | 12/12 |
| Cặp có điểm | 120/156 | **144/156** |
| Cặp không điểm | 36/156 | **12/156** |
| Cặp semantic-only | 12 (JOB13) | 12 (JOB11) |

132 cặp dùng 60/40; 12 cặp JOB11 dùng 100% ngữ nghĩa, Skill NULL. JOB07 và JOB09 đều có danh sách kỹ năng hợp lệ. Tỷ lệ có điểm tăng từ 76,92% lên 92,31%; đây là độ bao phủ tính điểm, không phải độ chính xác xếp hạng.

## Vấn đề còn lại

JOB13 hoàn thành phân tích nhưng `skill_resolution=insufficient`. Có claim UnknownToolXYZ với bằng chứng hợp lệ, đồng thời validator loại **2 claim required_skills**. Theo quy tắc hiện hành, danh sách kỹ năng hợp lệ rỗng kèm lỗi bằng chứng không được chuyển ngữ nghĩa thuần. Do đó cả 12 cặp JOB13 không có điểm, mã `job_required_skills_unverified`.

Kết quả này khác lượt trước và cho thấy Qwen vẫn có đầu ra chưa ổn định. Giữ đầy đủ raw JSON, rejected_claim_counts và kết quả; không retry chọn lọc hoặc sửa dữ liệu để tăng số cặp thành công.

## Kiểm chứng và bằng chứng

Runner đạt 1 test/2 assertions (database test và đủ 156 cặp), thời gian 5 phút 27,695 giây, peak PHP 64 MB. 55 checkpoint tích hợp PASS; điều đó không có nghĩa mọi cặp được tính điểm. Công thức/NULL và tính nhất quán Evaluation được kiểm tra riêng trong consistency-checks.csv.

12 Recommendation run completed, mỗi run 12 kết quả; 4 Evaluation mẫu completed. Không chạy lại bộ regression toàn bộ vì không đổi code nghiệp vụ. `ranking-comparison.csv` dùng 132 cặp đủ Semantic và Skill cho sáu phương pháp; thuật toán hiện hành xếp riêng 144 cặp completed. Nhãn đối chứng vẫn chưa xác nhận, không công bố Precision/Recall/F1/NDCG.

File chính: matching-results.csv, job-extraction-results.json, cv-extraction-results.json, ranking-comparison.csv, performance-results.csv, performance-summary.csv, inference-results.csv, consistency-checks.csv, outputs/, logs/run.txt và live-tests.xml.

Kết quả gốc trong thư mục cha giữ nguyên. Runner xác nhận schema/migration history db_job không thay đổi; không ghi dữ liệu nghiệp vụ vào database chính. Các tác vụ thật của website không được retry trong lần này.
