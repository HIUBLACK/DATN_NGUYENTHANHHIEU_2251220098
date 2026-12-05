<?php

// Chỉ tổng hợp CSV đã đo; không bootstrap Laravel hoặc truy cập database.
$directory = __DIR__.'/../../docs/ai-experiments';
function readRows(string $file): array
{
    $stream = fopen($file, 'r');
    $header = fgetcsv($stream);
    $rows = [];
    while (($values = fgetcsv($stream)) !== false) {
        $rows[] = array_combine($header, $values);
    }
    fclose($stream);

    return $rows;
}
function writeRows(string $file, array $rows): void
{
    $stream = fopen($file, 'w');
    fputcsv($stream, array_keys($rows[0]));
    foreach ($rows as $row) {
        fputcsv($stream, $row);
    }
    fclose($stream);
}
$groups = [];
foreach (readRows($directory.'/performance-results.csv') as $row) {
    $groups[$row['stage']][] = $row;
}
$summary = [];
foreach ($groups as $stage => $rows) {
    $successful = array_values(array_filter($rows, fn ($row) => in_array($row['status'], ['success', 'finished'], true)));
    $values = array_map(fn ($row) => (float) $row['seconds'], $successful);
    sort($values);
    $count = count($values);
    $summary[] = ['stage' => $stage, 'attempts' => count($rows), 'success_or_finished' => $count,
        'failed' => count($rows) - $count, 'mean_seconds' => $count ? round(array_sum($values) / $count, 6) : '',
        'min_seconds' => $count ? min($values) : '', 'max_seconds' => $count ? max($values) : '',
        'p95_seconds' => $count >= 20 ? $values[(int) ceil(0.95 * $count) - 1] : ''];
}
writeRows($directory.'/performance-summary.csv', $summary);
$pairs = readRows($directory.'/matching-results.csv');
$scored = array_values(array_filter($pairs, fn ($row) => $row['status'] === 'scored'));
$ranks = readRows($directory.'/ranking-comparison.csv');
$methods = [];
foreach ($ranks as $rank) {
    if ((int) $rank['rank'] === 1) {
        $methods[$rank['method']][] = $rank['cv_id'].' → '.$rank['job_id'];
    }
}
$report = "# Báo cáo thực nghiệm AI 3.9\n\n";
$report .= "## Trạng thái kết quả\n\nĐã chạy Qwen/OCR/embedding thật trên bộ giả lập. Có ".count($pairs).' cặp, '.count($scored).' cặp tính được đủ điểm; '.(count($pairs) - count($scored))." cặp unavailable. Đây là số liệu vận hành, **chưa phải độ chính xác chất lượng AI**. Nhãn độc lập chưa được xác nhận; không công bố Precision/Recall/F1 hoặc P@5/R@5/NDCG@5 chính thức.\n\n";
$report .= "## Thời gian đo thực tế\n\n| Công đoạn | Số mẫu | Thành công/hoàn tất | Lỗi | TB giây | Min | Max | P95 |\n| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |\n";
foreach ($summary as $row) {
    $report .= '| '.implode(' | ', array_values($row))." |\n";
}
$report .= "\nP95 nearest-rank chỉ báo khi n≥20. cv_total_processing đã gồm parser/OCR và Qwen, không cộng OCR standalone lần nữa. Batch20 là 20 lần Matching trực tiếp, chưa đo Queue/Recommendation end-to-end. `finished` của batch không có nghĩa mọi cặp thành công. Cache hit/miss xem matching-results.csv và outputs/cache-repeat.json; thời gian chờ Queue chưa đo.\n\n";
$report .= "## Xếp hạng quan sát, chưa có kết luận đúng/sai\n\n";
foreach ($methods as $method => $firsts) {
    $report .= '- '.$method.': '.implode('; ', $firsts).".\n";
}
$report .= "\nCác phương pháp có thể khác nhau ở top1; chưa có nhãn xác nhận nên không gọi phương pháp nào tốt hơn, không mặc định 60/40 tối ưu. Xem ranking-comparison.csv để đối chiếu toàn bộ hạng. Nhãn đề xuất cùng nghề không được dùng thay chuyên gia để kết luận này.\n\n";
$report .= "## Minh chứng và giới hạn\n\nPrompt/schema thật, JSON raw và validated nằm outputs/. So sánh hai lớp để thấy claim bị loại; completed không chứng minh trích xuất đủ. Chi tiết thiết kế, nhãn và baseline ở methodology.md; kỹ thuật ở technical-evidence.md; test lỗi ở error-test-results.md.\n\n";
$report .= "Tập 20 CV một trang/20 Job do dự án soạn, chưa có external corpus hoặc human agreement; các mẫu scan sạch và ngắn nên không đại diện scan mờ/nhiều cột. Ngôn ngữ/định dạng bị tương quan. Keyword dùng nguồn CV sạch, có lợi thế trước OCR. Chưa đo RAM toàn máy, cold boot kiểm soát, queue wait và pipeline Recommendation thật. Đánh giá chất lượng và ví dụ tốt/kém hơn keyword còn chờ nhãn.\n\n";
$report .= "Không thay source thuật toán production, database schema, model, trọng số 60/40 hoặc nghiệp vụ. Thử trên MariaDB ngẫu nhiên riêng, Screening tắt, Queue fake; không xử lý CV/Job production.\n";
$report .= "\n## Kiểm thử phần mềm và tài nguyên\n\nRegression ghi trong regression-tests.xml: 62 test đạt, 1 skip có chủ đích, 593 assertions. Lượt corpus live: 1 test điều phối đạt, 3 assertions; 400 cặp có điểm là phép đo thực tế, không phải 400 test độ chính xác.\n\n";
if (is_file($directory.'/resource-summary.json')) {
    $resources = json_decode(ltrim(file_get_contents($directory.'/resource-summary.json'), "\xEF\xBB\xBF"), true, flags: JSON_THROW_ON_ERROR);
    $report .= 'Tài nguyên: '.$resources['samples'].' mẫu, GPU cao nhất '.$resources['gpu_peak_percent'].'%, VRAM cao nhất '
        .$resources['vram_peak_mib'].' MiB; working set cộng các tiến trình liên quan cao nhất '
        .$resources['related_working_set_peak_bytes']." bytes. Đây là mẫu rời rạc, không phải peak tuyệt đối; bộ lấy mẫu bắt đầu sau vài tài liệu đầu, kết thúc sau lượt đo. Xem resource-samples.csv và environment-hardware.json.\n";
}
$report .= "\n## Việc cần hoàn thiện để dùng làm đánh giá chính thức\n\nNgười đánh giá độc lập phải duyệt 400 nhãn relevance và fact từng section; sau đó mới tính P/R/F1 và P@5/R@5/NDCG@5. Giữ snapshot dữ liệu/nhãn, ghi người duyệt và thời điểm, không xem điểm trước khi gán nhãn. Đợt này chỉ bàn giao kết quả đo thật và bảng chờ nhãn, không tuyên bố đã hoàn tất đánh giá chất lượng chính thức.\n";
file_put_contents($directory.'/experiment-report.md', $report);
echo 'Summarized '.count($pairs).' pairs; official quality metrics withheld pending independent labels.'.PHP_EOL;
