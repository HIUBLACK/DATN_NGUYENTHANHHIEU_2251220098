# Báo cáo thực nghiệm AI 3.9

## Trạng thái kết quả

Đã chạy Qwen/OCR/embedding thật trên bộ giả lập. Có 400 cặp, 400 cặp tính được đủ điểm; 0 cặp unavailable. Đây là số liệu vận hành, **chưa phải độ chính xác chất lượng AI**. Nhãn độc lập chưa được xác nhận; không công bố Precision/Recall/F1 hoặc P@5/R@5/NDCG@5 chính thức.

## Thời gian đo thực tế

| Công đoạn | Số mẫu | Thành công/hoàn tất | Lỗi | TB giây | Min | Max | P95 |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| pdf_parser | 20 | 20 | 0 | 0.001404 | 0.000399 | 0.015427 | 0.00162 |
| ocr_standalone | 11 | 11 | 0 | 1.557762 | 1.252098 | 2.41612 |  |
| pdf_pipeline | 20 | 20 | 0 | 0.811638 | 0.001569 | 1.706037 | 1.683314 |
| qwen_cv | 20 | 20 | 0 | 5.227218 | 3.716053 | 8.22364 | 6.204701 |
| cv_total_processing | 20 | 20 | 0 | 6.040238 | 3.727928 | 9.687892 | 7.595349 |
| qwen_job | 20 | 20 | 0 | 5.587792 | 4.791537 | 7.252562 | 6.396531 |
| embedding_matching | 400 | 400 | 0 | 0.083715 | 0.048125 | 2.876875 | 0.103635 |
| embedding_cache_repeat | 1 | 1 | 0 | 0.014032 | 0.014032 | 0.014032 |  |
| twenty_pair_batch | 20 | 20 | 0 | 1.717787 | 1.325636 | 4.115653 | 1.915217 |

P95 nearest-rank chỉ báo khi n≥20. cv_total_processing đã gồm parser/OCR và Qwen, không cộng OCR standalone lần nữa. Batch20 là 20 lần Matching trực tiếp, chưa đo Queue/Recommendation end-to-end. `finished` của batch không có nghĩa mọi cặp thành công. Cache hit/miss xem matching-results.csv và outputs/cache-repeat.json; thời gian chờ Queue chưa đo.

## Xếp hạng quan sát, chưa có kết luận đúng/sai

- keyword: CV01 → JOB01; CV02 → JOB02; CV03 → JOB03; CV04 → JOB04; CV05 → JOB05; CV06 → JOB06; CV07 → JOB07; CV08 → JOB08; CV09 → JOB09; CV10 → JOB10; CV11 → JOB11; CV12 → JOB12; CV13 → JOB13; CV14 → JOB14; CV15 → JOB15; CV16 → JOB16; CV17 → JOB17; CV18 → JOB18; CV19 → JOB19; CV20 → JOB20.
- skill: CV01 → JOB01; CV02 → JOB02; CV03 → JOB03; CV04 → JOB04; CV05 → JOB05; CV06 → JOB05; CV07 → JOB05; CV08 → JOB05; CV09 → JOB09; CV10 → JOB10; CV11 → JOB11; CV12 → JOB01; CV13 → JOB13; CV14 → JOB14; CV15 → JOB15; CV16 → JOB16; CV17 → JOB17; CV18 → JOB17; CV19 → JOB19; CV20 → JOB20.
- semantic: CV01 → JOB01; CV02 → JOB02; CV03 → JOB03; CV04 → JOB04; CV05 → JOB05; CV06 → JOB06; CV07 → JOB07; CV08 → JOB08; CV09 → JOB09; CV10 → JOB10; CV11 → JOB11; CV12 → JOB12; CV13 → JOB13; CV14 → JOB14; CV15 → JOB15; CV16 → JOB16; CV17 → JOB17; CV18 → JOB18; CV19 → JOB19; CV20 → JOB20.
- matching_50_50: CV01 → JOB01; CV02 → JOB02; CV03 → JOB03; CV04 → JOB04; CV05 → JOB05; CV06 → JOB06; CV07 → JOB07; CV08 → JOB08; CV09 → JOB09; CV10 → JOB10; CV11 → JOB11; CV12 → JOB12; CV13 → JOB13; CV14 → JOB14; CV15 → JOB15; CV16 → JOB16; CV17 → JOB17; CV18 → JOB18; CV19 → JOB19; CV20 → JOB20.
- matching_60_40: CV01 → JOB01; CV02 → JOB02; CV03 → JOB03; CV04 → JOB04; CV05 → JOB05; CV06 → JOB06; CV07 → JOB07; CV08 → JOB08; CV09 → JOB09; CV10 → JOB10; CV11 → JOB11; CV12 → JOB12; CV13 → JOB13; CV14 → JOB14; CV15 → JOB15; CV16 → JOB16; CV17 → JOB17; CV18 → JOB18; CV19 → JOB19; CV20 → JOB20.
- matching_40_60: CV01 → JOB01; CV02 → JOB02; CV03 → JOB03; CV04 → JOB04; CV05 → JOB05; CV06 → JOB06; CV07 → JOB07; CV08 → JOB08; CV09 → JOB09; CV10 → JOB10; CV11 → JOB11; CV12 → JOB12; CV13 → JOB13; CV14 → JOB14; CV15 → JOB15; CV16 → JOB16; CV17 → JOB17; CV18 → JOB18; CV19 → JOB19; CV20 → JOB20.

Các phương pháp có thể khác nhau ở top1; chưa có nhãn xác nhận nên không gọi phương pháp nào tốt hơn, không mặc định 60/40 tối ưu. Xem ranking-comparison.csv để đối chiếu toàn bộ hạng. Nhãn đề xuất cùng nghề không được dùng thay chuyên gia để kết luận này.

## Minh chứng và giới hạn

Prompt/schema thật, JSON raw và validated nằm outputs/. So sánh hai lớp để thấy claim bị loại; completed không chứng minh trích xuất đủ. Chi tiết thiết kế, nhãn và baseline ở methodology.md; kỹ thuật ở technical-evidence.md; test lỗi ở error-test-results.md.

Tập 20 CV một trang/20 Job do dự án soạn, chưa có external corpus hoặc human agreement; các mẫu scan sạch và ngắn nên không đại diện scan mờ/nhiều cột. Ngôn ngữ/định dạng bị tương quan. Keyword dùng nguồn CV sạch, có lợi thế trước OCR. Chưa đo RAM toàn máy, cold boot kiểm soát, queue wait và pipeline Recommendation thật. Đánh giá chất lượng và ví dụ tốt/kém hơn keyword còn chờ nhãn.

Không thay source thuật toán production, database schema, model, trọng số 60/40 hoặc nghiệp vụ. Thử trên MariaDB ngẫu nhiên riêng, Screening tắt, Queue fake; không xử lý CV/Job production.

## Kiểm thử phần mềm và tài nguyên

Regression ghi trong regression-tests.xml: 62 test đạt, 1 skip có chủ đích, 593 assertions. Lượt corpus live: 1 test điều phối đạt, 3 assertions; 400 cặp có điểm là phép đo thực tế, không phải 400 test độ chính xác.

Tài nguyên: 125 mẫu, GPU cao nhất 94%, VRAM cao nhất 2185 MiB; working set cộng các tiến trình liên quan cao nhất 539992064 bytes. Đây là mẫu rời rạc, không phải peak tuyệt đối; bộ lấy mẫu bắt đầu sau vài tài liệu đầu, kết thúc sau lượt đo. Xem resource-samples.csv và environment-hardware.json.

## Việc cần hoàn thiện để dùng làm đánh giá chính thức

Người đánh giá độc lập phải duyệt 400 nhãn relevance và fact từng section; sau đó mới tính P/R/F1 và P@5/R@5/NDCG@5. Giữ snapshot dữ liệu/nhãn, ghi người duyệt và thời điểm, không xem điểm trước khi gán nhãn. Đợt này chỉ bàn giao kết quả đo thật và bảng chờ nhãn, không tuyên bố đã hoàn tất đánh giá chất lượng chính thức.

## Bổ sung hoàn thiện — giữ nguyên kết quả ban đầu

Bản báo cáo trước bổ sung được giữ tại [experiment-report-initial.md](experiment-report-initial.md). Các bảng 400 cặp, 20 CV/20 Job và CSV ban đầu không bị sửa.

Đã bổ sung [CSV gán nhãn độc lập và hướng dẫn](review/README.md), công cụ tính chỉ số sau xác nhận, [25 cặp đối chứng khó riêng](hard-cases/README.md), [mã nguồn tiêu biểu](code-evidence.md) và phép đo **Recommendation qua Queue thật**: 1 lượt/20 tin, completed, 20 items, 10,798993 giây end-to-end. Vì vậy ghi chú “chưa đo Queue end-to-end” ở phần báo cáo ban đầu được cập nhật bằng phép đo bổ sung này; không thay số liệu batch Matching cũ.

[Chi tiết bàn giao, kiểm thử và giới hạn](completion-notes.md). Nhãn vẫn chưa được người đánh giá độc lập xác nhận; các chỉ số chất lượng chính thức chưa được tính. Kết quả mới cho thấy cả tình huống điểm khá cao dù khác kinh nghiệm/nhồi từ khóa, nên không kết luận 60/40 vượt trội.
