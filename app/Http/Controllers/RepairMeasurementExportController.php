<?php

namespace App\Http\Controllers;

use App\Models\RepairAttempt;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RepairMeasurementExportController extends Controller
{
    public function __invoke(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $output = fopen('php://output', 'wb');
            if ($output === false) {
                throw new \RuntimeException('Unable to open CSV stream.');
            }
            fputcsv($output, ['repair_id', 'set_id', 'set', 'catalog_card_id', 'card', 'run', 'method', 'variant', 'settings_json', 'finish', 'starting_weight_g', 'products_json', 'phase', 'timestamp_utc', 'weight_g', 'ambient_c', 'ambient_rh_percent', 'unexpected_result'], escape: '');
            foreach (RepairAttempt::query()->whereNotNull('shared_runs')->with(['set', 'card'])->lazyById(100) as $attempt) {
                foreach ($attempt->shared_runs ?? [] as $index => $run) {
                    foreach ($run['readings'] ?? [] as $reading) {
                        $row = [$attempt->id, $attempt->set->id, $attempt->set->name, $attempt->card?->id, $attempt->card?->name, $index + 1, $run['name'], $run['variant'] ?? '', json_encode($run['details'] ?? (object) []), $run['finish'] ?? '', $run['starting_weight'] ?? '', json_encode($run['products'] ?? []), $reading['phase'], $reading['time'].'Z', $reading['weight'], $reading['temp'] ?? '', $reading['rh'] ?? '', $run['unexpected'] ?? ''];
                        fputcsv($output, array_map(static fn ($value) => is_string($value) && ! is_numeric($value) && preg_match('/^\s*[=+@-]|^[\t\r]/', $value) ? "'".$value : $value, $row), escape: '');
                    }
                }
            }
            fclose($output);
        }, 'repair-measurements.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
