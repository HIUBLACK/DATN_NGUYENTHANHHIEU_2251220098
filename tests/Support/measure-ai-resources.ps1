param([int]$Samples = 600, [string]$OutputDirectory = '../../docs/ai-experiments')

# Lấy mẫu tài nguyên thật, không chỉnh PATH hoặc cấu hình hệ thống.
$experimentRoot = Join-Path $PSScriptRoot $OutputDirectory
$output = Join-Path $experimentRoot 'resource-samples.csv'
$stopFile = Join-Path $experimentRoot 'resources.stop'
$previousCpu = 0.0
$previousTime = Get-Date
for ($index = 0; $index -lt $Samples; $index++) {
    if (Test-Path -LiteralPath $stopFile) { break }
    $now = Get-Date
    $processes = @(Get-Process -ErrorAction SilentlyContinue | Where-Object { $_.ProcessName -match '^(ollama|php|tesseract|pdftoppm)' })
    $cpu = ($processes | Measure-Object CPU -Sum).Sum
    $elapsed = ($now - $previousTime).TotalSeconds
    $percent = if ($index -gt 0 -and $elapsed -gt 0 -and $cpu -ge $previousCpu) {
        [Math]::Round(100 * ($cpu - $previousCpu) / $elapsed / [Environment]::ProcessorCount, 2)
    } else { '' }
    $gpu = (& nvidia-smi --query-gpu=utilization.gpu,memory.used,memory.total --format=csv,noheader,nounits 2>$null) -split ','
    [PSCustomObject]@{
        utc = $now.ToUniversalTime().ToString('o')
        related_process_count = $processes.Count
        related_process_working_set_bytes = ($processes | Measure-Object WorkingSet64 -Sum).Sum
        approximate_related_cpu_percent = $percent
        gpu_utilization_percent = if ($gpu.Length -eq 3) { $gpu[0].Trim() } else { '' }
        gpu_memory_used_mib = if ($gpu.Length -eq 3) { $gpu[1].Trim() } else { '' }
        gpu_memory_total_mib = if ($gpu.Length -eq 3) { $gpu[2].Trim() } else { '' }
    } | Export-Csv -LiteralPath $output -NoTypeInformation -Append -Encoding UTF8
    $previousCpu = $cpu
    $previousTime = $now
    Start-Sleep -Seconds 2
}
