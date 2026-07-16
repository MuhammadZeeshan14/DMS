<?php

namespace App\Jobs;

use App\Models\File;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Process, Storage};

class VirusScanJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 120;

    public function __construct(public File $file) {}

    public function handle(): void
    {
        try {
            $path = Storage::disk(config('filesystems.default'))->path($this->file->file_path);
            $scan = $this->scanFile($path);
            $this->applyResult($scan);
        } catch (\Throwable $e) {
            Log::error("VirusScanJob failed for file {$this->file->id}: " . $e->getMessage());
            $this->applyResult([
                'status' => $this->failOpen() ? 'clean' : 'error',
                'engine' => $this->failOpen() ? 'fail_open' : 'error',
                'detail' => mb_substr($e->getMessage(), 0, 500),
            ]);
        }
    }

    /**
     * @param array{status:string,engine:string,detail:?string} $scan
     */
    private function applyResult(array $scan): void
    {
        $status = $scan['status'];
        $this->file->update(['virus_scan_status' => $status]);
        $this->file->setMeta('virus_scan_engine', $scan['engine']);
        if (!empty($scan['detail'])) {
            $this->file->setMeta('virus_scan_detail', $scan['detail']);
        }

        if ($status === 'clean') {
            MetadataExtractorJob::dispatchSync($this->file);
            return;
        }

        Log::warning("Virus scan non-clean for file {$this->file->id}", $scan);
    }

    private function failOpen(): bool
    {
        $configured = config('dms.virus_scan.fail_open');
        if ($configured === null) {
            // Local/dev: keep uploads usable. Production: fail closed unless overridden.
            return ! app()->environment('production');
        }

        return (bool) $configured;
    }

    /**
     * Prefer ClamAV (Linux production). On Windows, fall back to Microsoft Defender.
     * Missing scanner behaviour depends on fail_open (production → error).
     *
     * @return array{status:string,engine:string,detail:?string}
     */
    private function scanFile(string $path): array
    {
        $driver = strtolower((string) config('dms.virus_scan.driver', 'auto'));

        if (in_array($driver, ['auto', 'clamav'], true)) {
            $clam = $this->scanWithClamAv($path);
            if ($clam !== null) {
                return $clam;
            }
            if ($driver === 'clamav') {
                return $this->missingScannerResult('clamav_missing', 'ClamAV required but not found.');
            }
        }

        if (in_array($driver, ['auto', 'defender'], true) && PHP_OS_FAMILY === 'Windows') {
            $defender = $this->scanWithWindowsDefender($path);
            if ($defender !== null) {
                return $defender;
            }
            if ($driver === 'defender') {
                return $this->missingScannerResult('defender_missing', 'Windows Defender CLI not found.');
            }
        }

        if (in_array($driver, ['skip', 'none'], true)) {
            Log::info("Virus scan skipped for file {$this->file->id} (driver={$driver}).");
            return ['status' => 'clean', 'engine' => 'skipped', 'detail' => null];
        }

        return $this->missingScannerResult('none', 'No ClamAV/Defender scanner available');
    }

    private function missingScannerResult(string $engine, string $detail): array
    {
        if ($this->failOpen()) {
            Log::info("{$detail} — file {$this->file->id} marked clean (fail_open).");
            return ['status' => 'clean', 'engine' => $engine, 'detail' => $detail];
        }

        Log::error("{$detail} — file {$this->file->id} marked error (fail_closed / production).");
        return ['status' => 'error', 'engine' => $engine, 'detail' => $detail];
    }

    private function scanWithClamAv(string $path): ?array
    {
        $binary = config('dms.virus_scan.clamav_path') ?: $this->findClamscan();
        if (!$binary) {
            return null;
        }

        $result = Process::timeout(90)->run([$binary, '--no-summary', $path]);
        $output = trim($result->output() . "\n" . $result->errorOutput());

        if ($result->exitCode() === 2) {
            Log::warning('ClamAV scan error', ['file_id' => $this->file->id, 'exit_code' => $result->exitCode()]);
            return $this->failOpen()
                ? ['status' => 'clean', 'engine' => 'clamav_error', 'detail' => mb_substr($output, 0, 500)]
                : ['status' => 'error', 'engine' => 'clamav_error', 'detail' => mb_substr($output, 0, 500)];
        }

        $infected = $result->exitCode() === 1
            || (str_contains($output, 'FOUND') && ! str_contains($output, 'OK'));

        return [
            'status' => $infected ? 'infected' : 'clean',
            'engine' => 'clamav',
            'detail' => $output !== '' ? mb_substr($output, 0, 500) : null,
        ];
    }

    private function scanWithWindowsDefender(string $path): ?array
    {
        $exe = config('dms.virus_scan.defender_path') ?: $this->findMpCmdRun();
        if (!$exe || ! is_file($exe)) {
            return null;
        }

        $result = Process::timeout(90)->run([
            $exe, '-Scan', '-ScanType', '3', '-File', $path,
        ]);

        $output = trim($result->output() . "\n" . $result->errorOutput());
        $lower  = strtolower($output);

        $noThreat = str_contains($lower, 'found no threats')
            || str_contains($lower, 'no threats')
            || (str_contains($lower, 'scanning') && str_contains($lower, 'no threat'));

        $infected = ! $noThreat
            && (
                str_contains($lower, 'threat detected')
                || str_contains($lower, 'threats detected')
                || (str_contains($lower, 'threat') && str_contains($lower, 'detected'))
            );

        if ($noThreat || $result->successful()) {
            return [
                'status' => $infected ? 'infected' : 'clean',
                'engine' => 'windows_defender',
                'detail' => $output !== '' ? mb_substr($output, 0, 500) : null,
            ];
        }

        Log::warning('Windows Defender scan inconclusive', [
            'file_id'  => $this->file->id,
            'exit'     => $result->exitCode(),
        ]);

        return $this->failOpen()
            ? ['status' => 'clean', 'engine' => 'windows_defender_inconclusive', 'detail' => mb_substr($output, 0, 500)]
            : ['status' => 'error', 'engine' => 'windows_defender_inconclusive', 'detail' => mb_substr($output, 0, 500)];
    }

    private function findClamscan(): ?string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            foreach ([
                'C:\\Program Files\\ClamAV\\clamscan.exe',
                'C:\\Program Files (x86)\\ClamAV\\clamscan.exe',
            ] as $candidate) {
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
            $where = Process::run(['where', 'clamscan']);
            $line = trim(explode("\n", $where->output())[0] ?? '');

            return ($line && is_file($line)) ? $line : null;
        }

        $which = Process::run(['bash', '-lc', 'command -v clamscan || command -v clamdscan']);
        $line = trim(explode("\n", $which->output())[0] ?? '');

        return $line !== '' ? $line : null;
    }

    private function findMpCmdRun(): ?string
    {
        $configured = config('dms.virus_scan.defender_path');
        if ($configured && is_file($configured)) {
            return $configured;
        }

        $fixed = 'C:\\Program Files\\Windows Defender\\MpCmdRun.exe';
        if (is_file($fixed)) {
            return $fixed;
        }

        $platformRoot = 'C:\\ProgramData\\Microsoft\\Windows Defender\\Platform';
        if (is_dir($platformRoot)) {
            $dirs = glob($platformRoot . '\\*', GLOB_ONLYDIR) ?: [];
            rsort($dirs);
            foreach ($dirs as $dir) {
                $candidate = $dir . '\\MpCmdRun.exe';
                if (is_file($candidate)) {
                    return $candidate;
                }
            }
        }

        return null;
    }
}
