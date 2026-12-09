<?php

namespace App\Http\Controllers;

use App\Models\RepairAttempt;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RepairWeightCalculatorController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $request->validate([
            'method' => 'required_with:hours|string|max:350',
            'era' => 'nullable|string|max:350',
            'hours' => 'required_with:method|numeric|gt:0|max:87600',
            'weight' => 'required_with:method|numeric|gt:0|max:1000',
        ]);
        $methodFilter = $request->string('method')->toString();
        $eraFilter = $request->string('era')->toString();
        $hours = $request->float('hours');
        $weight = $request->float('weight');
        $methods = [];
        $eras = [];
        $runCount = 0;
        $changes = [];
        $reports = [];
        foreach (RepairAttempt::query()->whereNotNull('shared_runs')->with('set')->lazyById(100) as $attempt) {
            $era = $attempt->set->game->label().' · '.($attempt->set->series ?: $attempt->set->name);
            $repairChanges = [];
            foreach ($attempt->shared_runs ?? [] as $run) {
                $method = $run['name'].(empty($run['variant']) ? '' : ' ('.$run['variant'].')');
                $methods[$method] = true;
                $eras[$era] = true;
                if ($method !== $methodFilter || ($eraFilter !== '' && $era !== $eraFilter)) {
                    continue;
                }
                if (! empty($run['unexpected'])) {
                    $reports[$attempt->id] = ['id' => $attempt->id, 'title' => $attempt->title, 'result' => $run['unexpected']];
                }
                $change = $this->fractionalChange($run['readings'] ?? [], $hours);
                if ($change !== null) {
                    $repairChanges[] = $change;
                    $runCount++;
                }
            }
            if ($repairChanges !== []) {
                $changes[] = collect($repairChanges)->median();
            }
        }
        ksort($methods, SORT_NATURAL | SORT_FLAG_CASE);
        ksort($eras, SORT_NATURAL | SORT_FLAG_CASE);

        return Inertia::render('repair-bible/calculator', [
            'methods' => array_keys($methods), 'eras' => array_keys($eras), 'input' => $request->only(['method', 'era', 'hours', 'weight']),
            'result' => $methodFilter !== '' ? [
                'runs' => $runCount, 'repairs' => count($changes), 'reports' => array_values($reports),
                'weight' => count($changes) >= 3 ? round($weight * (1 + collect($changes)->median()), 4) : null,
            ] : null,
        ]);
    }

    /**
     * Interpolate between adjacent measured weights, relative to the run's starting weight.
     *
     * @param  list<array{phase:string,time:string,weight:numeric-string|float|int}>  $readings
     */
    private function fractionalChange(array $readings, float $hours): ?float
    {
        usort($readings, fn (array $a, array $b): int => strcmp($a['time'], $b['time']));
        if (count($readings) < 2 || $readings[0]['phase'] !== 'start'
            || count(array_keys(array_column($readings, 'phase'), 'start', true)) !== 1
            || count(array_unique(array_column($readings, 'time'))) !== count($readings)) {
            return null;
        }
        $start = strtotime($readings[0]['time'].' UTC');
        $baseline = (float) $readings[0]['weight'];
        if ($baseline <= 0 || $start === false) {
            return null;
        }
        $target = $hours * 3600;
        $previousTime = 0;
        $previousWeight = $baseline;
        foreach (array_slice($readings, 1) as $reading) {
            $elapsed = strtotime($reading['time'].' UTC') - $start;
            $weight = (float) $reading['weight'];
            if ($elapsed >= $target) {
                $fraction = ($target - $previousTime) / ($elapsed - $previousTime);

                return ($previousWeight + $fraction * ($weight - $previousWeight)) / $baseline - 1;
            }
            if ($reading['phase'] === 'finish') {
                break;
            }
            $previousTime = $elapsed;
            $previousWeight = $weight;
        }

        return null;
    }
}
