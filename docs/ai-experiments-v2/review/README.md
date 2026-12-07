# Gán nhãn độc lập

Thư mục này chỉ gồm dữ liệu nguồn và bảng nhãn trống; không đưa điểm VIEJOB AI vào quá trình gán nhãn.

- 12 PDF gốc, 13 Job TXT gốc. CV*-source-text.txt là văn bản máy đọc, cần đối chiếu PDF để phát hiện lỗi OCR; không mặc định là Ground Truth.
- relevance-labels.csv: 156 cặp. Điền nhãn 0 không phù hợp, 1 ít phù hợp, 2 phù hợp, 3 rất phù hợp; giải thích, người đánh giá, thời điểm xác nhận và status.
- extraction-labels.csv: điền các thông tin chuẩn theo nhóm, kèm trích dẫn gốc. Một claim đúng bằng chứng nhưng sai nhóm phải được ghi nhận phân loại sai.
- Nhãn do ChatGPT đề xuất chưa được người đánh giá xác nhận không phải Ground Truth chính thức. Không xem điểm hệ thống trước khi gán nhãn.

Sau khi nhãn được xác nhận mới tính Precision/Recall/F1 và P@5/R@5/NDCG@5. Nhãn >=2 là phù hợp; NDCG cần ghi rõ gain (ví dụ 2^relevance−1). Không chọn nhãn để tối ưu công thức 60/40.
