<?php

namespace App\Console\Commands;

use App\Models\VendorAudit;
use App\Services\VendorFileService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MigrateAuditTempFiles extends Command
{
    protected $signature = 'vendor-audit:migrate-temp-files {--dry-run : Simulasi tanpa memindahkan file atau mengubah database}';
    protected $description = 'Pindahkan file kuesioner audit on-desk dari storage public temp_vendor ke disk privat vendor_documents';

    public function handle(VendorFileService $fileService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $moved = 0;
        $missing = 0;
        $updatedAudits = 0;

        VendorAudit::with('application')
            ->whereNotNull('questionnaire_payload')
            ->chunkById(100, function ($audits) use ($fileService, $dryRun, &$moved, &$missing, &$updatedAudits) {
                foreach ($audits as $audit) {
                    if (!$audit->application) {
                        continue;
                    }

                    $payload = $audit->questionnaire_payload ?? [];
                    $changed = false;

                    $walk = function ($value, string $fieldKey) use (&$walk, $audit, $fileService, $dryRun, &$moved, &$missing, &$changed) {
                        if (is_array($value)) {
                            return array_map(fn ($item) => $walk($item, $fieldKey), $value);
                        }

                        if (!is_string($value) || trim($value) === '') {
                            return $value;
                        }

                        $path = trim($value);
                        if (preg_match('/storage\/(temp_vendor\/.+)$/', $path, $matches)) {
                            $path = $matches[1];
                        }
                        $path = ltrim($path, '/');

                        if (!str_starts_with($path, 'temp_vendor/')) {
                            return $value;
                        }

                        if (!Storage::disk('public')->exists($path)) {
                            $missing++;
                            $this->warn("[MISSING] audit #{$audit->id} field {$fieldKey}: {$path}");
                            return $value;
                        }

                        if ($dryRun) {
                            $moved++;
                            $this->line("[DRY-RUN] audit #{$audit->id} field {$fieldKey}: {$path} -> vendor_docs/audit/{$audit->id}/...");
                            return $value;
                        }

                        $stored = $fileService->storeFromTempPath(
                            $audit->application,
                            $path,
                            'vendor_docs/audit/' . $audit->id,
                            'audit_questionnaire',
                            $fieldKey,
                            $audit->id,
                            null
                        );

                        if ($stored) {
                            $moved++;
                            $changed = true;
                            $this->info("[MOVED] audit #{$audit->id} field {$fieldKey}: {$path} -> {$stored}");
                            return $stored;
                        }

                        return $value;
                    };

                    foreach ($payload as $key => $value) {
                        $payload[$key] = $walk($value, (string) $key);
                    }

                    if ($changed && !$dryRun) {
                        $audit->update(['questionnaire_payload' => $payload]);
                        $updatedAudits++;
                    }
                }
            });

        $prefix = $dryRun ? '[DRY-RUN] ' : '';
        $this->info("{$prefix}Selesai. File diproses: {$moved}, audit diperbarui: {$updatedAudits}, file hilang: {$missing}.");

        return self::SUCCESS;
    }
}
