<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LengthException;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class AICvOcrService
{
    public const ERROR_MESSAGES = [
        'ocr_tools_missing' => 'Máy chủ chưa cấu hình đủ Poppler và Tesseract để đọc CV scan.',
        'ocr_languages_missing' => 'Máy chủ thiếu dữ liệu OCR tiếng Việt hoặc tiếng Anh.',
        'ocr_process_unavailable' => 'Máy chủ chưa thể khởi động tiến trình OCR.',
        'ocr_timeout' => 'OCR vượt thời gian xử lý. Hãy dùng PDF có văn bản hoặc giảm số trang scan.',
        'ocr_page_limit' => 'CV vượt giới hạn số trang OCR. Hãy rút gọn PDF hoặc dùng PDF có văn bản.',
        'ocr_image_limit' => 'Ảnh trang vượt giới hạn OCR. Hãy xuất lại CV ở khổ giấy thông thường.',
        'ocr_pdf_unreadable' => 'Không đọc được trang PDF để chạy OCR. Hãy xuất lại tệp PDF.',
        'ocr_no_text' => 'OCR không tìm thấy đủ văn bản. Hãy tải PDF có chữ hoặc bản scan rõ hơn.',
        'ocr_execution_failed' => 'Không thể hoàn tất OCR. Hãy thử lại hoặc dùng PDF có văn bản.',
    ];

    /** Chỉ render trang thiếu chữ, lần lượt từng ảnh trong một thư mục private riêng. */
    public function readPages(string $pdf, array $pageNumbers, int $pageCount): array
    {
        if (count($pageNumbers) > 10 || $pageCount > 50) {
            throw new RuntimeException('ocr_page_limit');
        }
        $pdfInfo = $this->executable('pdfinfo');
        $renderer = $this->executable('pdftoppm');
        $tesseract = $this->executable('tesseract');
        $directory = Storage::disk('local')->path('resume-ocr/'.Str::uuid());
        $deadline = hrtime(true) / 1e9 + 45;

        try {
            File::makeDirectory($directory, 0700, true);
            $pdfPath = $directory.'/input.pdf';
            if (File::put($pdfPath, $pdf) !== strlen($pdf)) {
                throw new RuntimeException('ocr_execution_failed');
            }
            $languageArgs = [];
            if ($dataPath = config('ai.ocr.tessdata')) {
                $languageArgs = ['--tessdata-dir', $dataPath];
            }
            $languages = $this->run([$tesseract, '--list-langs', ...$languageArgs], $directory, $deadline, 'ocr_languages_missing');
            foreach (['vie', 'eng'] as $language) {
                if (! preg_match('/^'.$language.'\s*$/m', $languages)) {
                    throw new RuntimeException('ocr_languages_missing');
                }
            }
            $info = $this->run([
                $pdfInfo, '-f', '1', '-l', (string) $pageCount, '-box', $pdfPath,
            ], $directory, $deadline, 'ocr_pdf_unreadable');
            if (! preg_match('/^Pages:\s+(\d+)/m', $info, $count) || (int) $count[1] !== $pageCount) {
                throw new RuntimeException('ocr_pdf_unreadable');
            }
            // Kiểm tra toàn bộ kích thước cần render trước khi tạo ảnh đầu tiên.
            $pixelLimits = [];
            foreach ($pageNumbers as $number) {
                $pixelLimits[$number] = $this->pixelLimit($info, $number, $pageCount === 1);
            }
            $texts = [];
            foreach ($pixelLimits as $number => $maxSide) {
                $imageBase = $directory.'/page';
                $image = $imageBase.'.png';
                try {
                    $this->run([
                        $renderer, '-f', (string) $number, '-l', (string) $number,
                        '-cropbox', '-singlefile', '-gray', '-r', '200', '-scale-to', (string) $maxSide,
                        '-png', $pdfPath, $imageBase,
                    ], $directory, $deadline, 'ocr_pdf_unreadable');
                    $this->checkImage($image, $maxSide);
                    // Tesseract Windows có thể lỗi khi đường dẫn ảnh tuyệt đối chứa ký tự có dấu.
                    $texts[$number] = $this->run([
                        $tesseract, basename($image), 'stdout', '-l', 'vie+eng', '--dpi', '200', ...$languageArgs,
                    ], $directory, $deadline, 'ocr_execution_failed');
                } finally {
                    File::delete($image);
                }
            }

            return $texts;
        } finally {
            File::deleteDirectory($directory);
        }
    }

    private function pixelLimit(string $info, int $page, bool $singlePage): int
    {
        $coordinate = '(-?\d+(?:\.\d+)?)';
        $prefix = 'Page[ \t]+'.$page.'[ \t]+';
        if ($singlePage) {
            $prefix = '(?:'.$prefix.')?';
        }
        $pattern = '/^'.$prefix.'CropBox:[ \t]+'.implode('[ \t]+', array_fill(0, 4, $coordinate)).'/m';
        if (! preg_match($pattern, $info, $box)) {
            throw new RuntimeException('ocr_pdf_unreadable');
        }
        $width = ceil(abs((float) $box[3] - (float) $box[1]) * 200 / 72);
        $height = ceil(abs((float) $box[4] - (float) $box[2]) * 200 / 72);
        if (min($width, $height) < 1 || max($width, $height) > 3200 || $width * $height > 8_000_000) {
            throw new RuntimeException('ocr_image_limit');
        }

        return (int) max($width, $height);
    }

    private function checkImage(string $image, int $maxSide): void
    {
        if (! is_file($image)) {
            throw new RuntimeException('ocr_pdf_unreadable');
        }
        if (filesize($image) > 10 * 1024 * 1024) {
            throw new RuntimeException('ocr_image_limit');
        }
        $size = @getimagesize($image);
        if (! $size || $size[2] !== IMAGETYPE_PNG) {
            throw new RuntimeException('ocr_pdf_unreadable');
        }
        if (max($size[0], $size[1]) > $maxSide || $size[0] * $size[1] > 8_000_000) {
            throw new RuntimeException('ocr_image_limit');
        }
    }

    private function executable(string $name): string
    {
        $path = config('ai.ocr.'.$name);
        if (! is_string($path) || ! preg_match('~^(?:[A-Za-z]:[\\\\/]|/)~', $path) || ! is_file($path)) {
            throw new RuntimeException('ocr_tools_missing');
        }

        return $path;
    }

    /** Giới hạn thời gian theo lệnh và toàn lượt. Chỉ đưa mã lỗi cố định lên Queue. */
    protected function run(array $arguments, string $directory, float $deadline, string $failure): string
    {
        $remaining = $deadline - hrtime(true) / 1e9;
        if ($remaining <= 0) {
            throw new RuntimeException('ocr_timeout');
        }
        $process = null;
        try {
            $process = new Process($arguments, $directory, [
                'LC_ALL' => 'C', 'OMP_THREAD_LIMIT' => '2',
            ], null, min(15, $remaining));
            $outputBytes = 0;
            $process->run(function ($type, $output) use (&$outputBytes) {
                $outputBytes += strlen($output);
                if ($outputBytes > 131072) {
                    throw new LengthException;
                }
            });
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('ocr_timeout');
        } catch (LengthException) {
            throw new RuntimeException('ocr_execution_failed');
        } catch (Throwable) {
            throw new RuntimeException('ocr_process_unavailable');
        } finally {
            if ($process?->isRunning()) {
                $process->stop(0);
            }
        }
        if (! $process->isSuccessful()) {
            throw new RuntimeException($failure);
        }
        $output = $process->getOutput();
        if (! mb_check_encoding($output, 'UTF-8')) {
            throw new RuntimeException('ocr_execution_failed');
        }

        return $output;
    }
}
