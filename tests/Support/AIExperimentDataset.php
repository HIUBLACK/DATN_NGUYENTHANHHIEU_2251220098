<?php

namespace Tests\Support;

use App\Support\JobCatalog;

/** Tập giả lập cố định để người đánh giá độc lập duyệt; tuyệt đối không coi nhãn đề xuất là Ground Truth. */
class AIExperimentDataset
{
    public static function records(): array
    {
        $rows = [
            ['Backend Laravel', 'web', 'vi', [100, 101, 102, 2], 'Phát triển API đặt hàng và xử lý giao dịch bán hàng. Tối ưu truy vấn cơ sở dữ liệu.', 'Xây dựng API thương mại điện tử. Duy trì tính nhất quán đơn hàng và tối ưu MySQL.'],
            ['Backend Java', 'web', 'en', [121, 135, 133, 2], 'Implemented payment services and transaction reconciliation. Wrote integration tests.', 'Build banking payment APIs. Reconcile transactions and maintain integration tests.'],
            ['Frontend React', 'frontend', 'vi', [106, 107, 108, 5], 'Xây dựng giao diện quản lý khách hàng. Kiểm tra hiển thị trên điện thoại.', 'Phát triển dashboard khách hàng bằng React. Bảo đảm giao diện responsive.'],
            ['Frontend Vue', 'frontend', 'en', [127, 123, 108, 5], 'Built inventory screens and reusable interface components. Improved keyboard navigation.', 'Develop warehouse user interfaces. Create accessible reusable Vue components.'],
            ['Data Analyst Business', 'analytics', 'vi', [114, 118, 143, 119], 'Phân tích doanh thu và hành vi khách hàng. Xây dựng báo cáo hiệu quả kinh doanh.', 'Phân tích doanh thu bán hàng và phân khúc khách hàng. Xây dựng dashboard cho bộ phận kinh doanh.'],
            ['Data Analyst Environment', 'analytics', 'en', [114, 118, 143, 119], 'Analyzed rainfall and temperature records. Built dashboards for air quality monitoring.', 'Analyze weather and environmental observations. Report air quality trends and rainfall anomalies.'],
            ['Machine Learning Engineer', 'data', 'vi', [118, 120, 141, 175], 'Huấn luyện mô hình phát hiện lỗi sản phẩm. Đánh giá sai số trên tập kiểm thử.', 'Phát triển mô hình nhận diện lỗi hình ảnh công nghiệp. Quản lý tập dữ liệu và đánh giá mô hình.'],
            ['Data Engineer', 'data', 'en', [118, 114, 159, 133], 'Built event ingestion pipelines. Validated data quality and recovered failed daily loads.', 'Maintain streaming data pipelines. Implement schema validation and reliable ETL jobs.'],
            ['DevOps Engineer', 'operations', 'vi', [105, 110, 109, 145], 'Triển khai ứng dụng bằng container. Theo dõi sự cố và tự động hóa phát hành.', 'Vận hành Kubernetes và pipeline CI/CD. Giảm lỗi triển khai và giám sát hệ thống.'],
            ['Cloud Engineer', 'operations', 'en', [129, 146, 109, 105], 'Provisioned cloud networks and compute instances. Reviewed infrastructure cost and access controls.', 'Design AWS infrastructure with Terraform. Manage network security and cloud cost.'],
            ['Manual QA', 'testing', 'vi', [169, 113, 151, 115], 'Viết kịch bản kiểm thử quy trình thanh toán. Báo cáo và xác nhận lỗi phần mềm.', 'Kiểm thử chức năng ứng dụng bán hàng. Quản lý lỗi và kiểm tra API bằng Postman.'],
            ['Automation QA', 'testing', 'en', [172, 122, 121, 145], 'Automated browser regression tests. Investigated flaky tests and published CI test reports.', 'Build Selenium regression suites. Integrate automated checks into release pipelines.'],
            ['Android Developer', 'mobile', 'vi', [136, 167, 166, 2], 'Phát triển màn hình đặt vé trên Android. Đồng bộ thông báo và dữ liệu người dùng.', 'Xây dựng ứng dụng đặt vé Android bằng Kotlin. Tích hợp thông báo Firebase.'],
            ['Flutter Developer', 'mobile', 'en', [116, 117, 166, 2], 'Built cross-platform delivery tracking screens. Tested offline synchronization.', 'Develop Flutter applications for delivery operations. Support offline data synchronization.'],
            ['Unity Game Developer', 'game', 'vi', [149, 124, 166, 2], 'Phát triển điều khiển nhân vật và hệ thống nhiệm vụ. Tối ưu tốc độ khung hình.', 'Xây dựng gameplay Unity bằng C#. Tối ưu trò chơi di động và tích hợp Firebase.'],
            ['Unreal Game Developer', 'game', 'en', [150, 1, 2], 'Implemented multiplayer combat and animation systems. Profiled rendering performance.', 'Develop Unreal gameplay in C++. Optimize multiplayer combat and rendering.'],
            ['UI Designer', 'design', 'vi', [4, 111], 'Thiết kế màn hình đăng ký và thanh toán. Xây dựng thư viện giao diện nhất quán.', 'Thiết kế giao diện ứng dụng bằng Figma. Bàn giao hệ thống giao diện cho nhóm phát triển.'],
            ['UX Researcher', 'design', 'en', [4, 112], 'Interviewed product users and tested onboarding prototypes. Summarized usability findings.', 'Conduct user research and usability studies. Translate evidence into prototype improvements.'],
            ['Linux Administrator', 'systems', 'vi', [109, 174, 173], 'Cấu hình máy chủ và sao lưu dữ liệu. Phân tích nhật ký để xử lý sự cố.', 'Vận hành Linux và Nginx. Kiểm tra sao lưu và tự động hóa quản trị bằng Bash.'],
            ['Database Administrator', 'systems', 'en', [102, 133, 114, 109], 'Maintained database backups and replication. Diagnosed slow queries and recovery failures.', 'Administer relational databases. Improve query performance and validate disaster recovery.'],
        ];
        $records = [];
        foreach ($rows as $index => [$role, $family, $language, $skills, $cvDuties, $jobDuties]) {
            $number = $index + 1;
            $names = array_map(fn ($id) => JobCatalog::find('skills', $id)->name, $skills);
            $student = in_array($number, [3, 14], true);
            $experience = $student ? ($language === 'vi' ? 'Chưa có kinh nghiệm làm việc; dự án học tập.' : 'No professional experience; student project.')
                : ($language === 'vi' ? 'Có 2 năm kinh nghiệm chuyên môn.' : 'Two years of professional experience.');
            $cv = $role."\n".$experience."\n".($language === 'vi' ? 'Kỹ năng: ' : 'Skills: ').implode(', ', $names).".\n".$cvDuties;
            if ($number === 10) {
                $cv .= "\n".$cvDuties; // Một mẫu có thông tin lặp để kiểm tra chuẩn hóa.
            }
            $job = $role."\n".($language === 'vi' ? 'Yêu cầu: ' : 'Required skills: ').implode(', ', $names).".\n".$jobDuties
                ."\n".($language === 'vi' ? 'Yêu cầu 1–3 năm kinh nghiệm. Tốt nghiệp đại học. Phúc lợi: bảo hiểm và thưởng cuối năm.'
                    : 'Require 1–3 years of experience. Bachelor degree required. Benefits: insurance and annual bonus.');
            $records[] = ['cv_id' => sprintf('CV%02d', $number), 'job_id' => sprintf('JOB%02d', $number),
                'role' => $role, 'family' => $family, 'language' => $language,
                'format' => $language === 'vi' || $number === 12 ? 'scan' : 'text',
                'skill_ids' => $skills, 'skill_names' => $names, 'cv_text' => $cv, 'job_text' => $job,
                'cv_duties' => $cvDuties, 'job_duties' => $jobDuties, 'experience' => $experience];
        }

        return $records;
    }

    /** PDF text dùng Helvetica tiếng Anh; PDF scan dùng ảnh thật, không chèn lớp chữ ẩn. */
    public static function pdf(string $text, bool $scan): string
    {
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', ''];
        if ($scan) {
            $image = imagecreatetruecolor(1240, 1754);
            imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
            $black = imagecolorallocate($image, 0, 0, 0);
            $font = 'C:/Windows/Fonts/arial.ttf';
            if (! is_file($font)) {
                throw new \RuntimeException('Missing Arial font for synthetic scan.');
            }
            $lines = explode("\n", wordwrap($text, 78, "\n"));
            foreach ($lines as $index => $line) {
                imagettftext($image, 23, 0, 60, 90 + $index * 45, $black, $font, $line);
            }
            ob_start();
            imagejpeg($image, null, 92);
            $jpeg = ob_get_clean();
            imagedestroy($image);
            $stream = 'q 595 0 0 842 0 0 cm /Scan Do Q';
            $objects[] = '<< /Type /XObject /Subtype /Image /Width 1240 /Height 1754 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg).">>\nstream\n".$jpeg."\nendstream";
            $resource = '/XObject << /Scan 4 0 R >>';
        } else {
            $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
            $resource = '/Font << /F1 4 0 R >>';
            $stream = "BT /F1 12 Tf 40 790 Td 18 TL\n";
            foreach (explode("\n", wordwrap($text, 78, "\n")) as $line) {
                $stream .= '('.str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $line).") Tj T*\n";
            }
            $stream .= 'ET';
        }
        $objects[2] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << '.$resource.' >> /Contents 5 0 R >>';
        $objects[] = '<< /Length '.strlen($stream).">>\nstream\n".$stream."\nendstream";
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
    }
}
