# Tập đối chứng khó độc lập

5 CV và 5 Job giả lập, 25 cặp, tiếng Việt/Anh. Nội dung trong dataset.json; không thay 20 CV/20 Job ban đầu. Các ca được xác định trước khi chạy model, không điều chỉnh nội dung/trọng số theo điểm. Tập này là stress case nhỏ, không đại diện phân phối tuyển dụng.

- HC01/HJ01: cách diễn đạt khác (shoppers stopped buying / churn, lifetime value), cùng ngữ cảnh thương mại.
- HC02/HJ02: cùng SQL/Python/Excel, sinh viên so với Head of Analytics.
- HC03/HJ03: nhiều từ khóa nhưng chỉ viết glossary, có câu phủ định việc triển khai thực tế.
- HC04/HJ03: CV tiếng Việt, Job tiếng Anh.
- HC05/HJ01–04: một CV có kinh nghiệm liên quan nhiều vai trò; chưa có nhãn chuyên gia.

Qwen thật xử lý 10 tài liệu, embedding thật tính 25 cặp; kết quả lưu riêng tại matching-results.csv. Skill do matchSkills hiện hành tính từ claim CV và yêu cầu Job, không gán tay. 50/50 và 40/60 chỉ là đối chứng offline; 60/40 gọi totalScore. Không bật Screening/dispatch Queue. JUnit: hard-tests.xml ở thư mục cha, 1 test điều phối đạt, 2 assertions, tổng 92,968 giây.

| Ca | Keyword | Skill | Semantic | 60/40 |
| --- | ---: | ---: | ---: | ---: |
| HC01/HJ01 | 36,84 | 100 | 74,19 | 84,52 |
| HC02/HJ02 | 27,27 | 100 | 61,08 | 76,65 |
| HC03/HJ03 | 41,18 | 100 | 72,05 | 83,23 |
| HC04/HJ03 | 17,65 | 100 | 80,79 | 88,48 |
| HC05/HJ02 | 27,27 | 100 | 83,48 | 90,09 |

Quan sát: ngữ nghĩa cross-language có điểm cao khi giao token thấp; đây không phải bằng chứng độ chính xác tốt hơn keyword vì thang điểm khác nhau. CV glossary và CV sinh viên vẫn nhận total khá cao do Skill=100 đóng góp 40 điểm. Cosine không phải bộ kiểm tra logic phủ định hoặc điều kiện số năm. Cần nhãn để đánh giá ranking chính thức; không mặc định 60/40 tối ưu.

Baseline keyword tập khó: coverage token toàn văn Job trong CV, lower-case Unicode, tokenizer như tập ban đầu, không stemming/dịch. **Khác query tập ban đầu** (role+skills+duties) nên không gộp điểm/metric hai corpus. `blind-labels.csv` không chứa điểm AI, cần reviewer điền nhãn/nhận xét/status. Script đánh giá chính thức của tập gốc chưa nhập tự động corpus này; phải đánh giá riêng khi có nhãn.

Tái lập trên DB test: `php tests/Database/models.php --auth --ai-hard-experiment`. Lưu một bản thư mục kết quả trước khi chạy lại, không thay nhãn đã có. Hiện không cần chạy lại AI để đọc/đối chiếu kết quả đã lưu.
